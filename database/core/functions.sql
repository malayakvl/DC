CREATE OR REPLACE FUNCTION core._balance_documents(p_schema text, p_patient_id bigint DEFAULT NULL::bigint, p_filial_id bigint DEFAULT NULL::bigint)
 RETURNS TABLE(document_type text, document_id bigint, document_number text, document_date date, patient_id bigint, patient_name text, filial_id bigint, amount numeric, direction text, running_balance numeric)
 LANGUAGE plpgsql
AS $function$
BEGIN
    RETURN QUERY EXECUTE format($f$

        SELECT
            t.*,
            SUM(
                CASE t.direction
                    WHEN 'debit'  THEN t.amount
                    WHEN 'credit' THEN -t.amount
                END
            ) OVER (
                PARTITION BY t.patient_id
                ORDER BY
                    t.document_date,
                    CASE t.direction
                        WHEN 'debit'  THEN 1
                        WHEN 'credit' THEN 2
                    END,
                    t.document_id
            ) AS running_balance
        FROM (
            -- =========================
            -- АКТЫ
            -- =========================
            SELECT
                'act'::text                                AS document_type,
                a.id::bigint                               AS document_id,
                a.act_number::text                         AS document_number,
                a.act_date::date                           AS document_date,
                a.patient_id::bigint                       AS patient_id,
                (u.last_name || ' ' || u.first_name)::text AS patient_name,
                a.filial_id::bigint                        AS filial_id,
                a.total_amount::numeric                    AS amount,
                'debit'::text                              AS direction
            FROM %I.acts a
            JOIN %I.patients pt ON pt.id = a.patient_id
            JOIN core.users u   ON u.id = pt.user_id
            WHERE
                (%L IS NULL OR a.patient_id = %L)
            AND (%L IS NULL OR a.filial_id = %L)

            UNION ALL

            -- =========================
            -- ПЛАТЕЖИ
            -- =========================
            SELECT
                'payment'::text                            AS document_type,
                p.id::bigint                               AS document_id,
                p.payment_number::text                     AS document_number,
                p.payment_date::date                       AS document_date,
                p.patient_id::bigint                       AS patient_id,
                (u.last_name || ' ' || u.first_name)::text AS patient_name,
                p.filial_id::bigint                        AS filial_id,
                p.amount::numeric                          AS amount,
                'credit'::text                             AS direction
            FROM %I.payments p
            JOIN %I.patients pt ON pt.id = p.patient_id
            JOIN core.users u   ON u.id = pt.user_id
            WHERE
                (%L IS NULL OR p.patient_id = %L)
            AND (%L IS NULL OR p.filial_id = %L)

        ) t
        ORDER BY
            patient_id,
            document_date,
            CASE direction
                WHEN 'debit'  THEN 1
                WHEN 'credit' THEN 2
            END,
            document_id

    $f$,
        -- acts
        p_schema, p_schema,
        p_patient_id, p_patient_id,
        p_filial_id,  p_filial_id,

        -- payments
        p_schema, p_schema,
        p_patient_id, p_patient_id,
        p_filial_id,  p_filial_id
    );
END;
$function$
;
CREATE OR REPLACE FUNCTION core._get_income_invoices_by_clinic(p_schema_name text, p_store_ids bigint[] DEFAULT NULL::bigint[], p_supplier_id bigint DEFAULT NULL::bigint, p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date, p_limit integer DEFAULT 50, p_offset integer DEFAULT 0)
 RETURNS TABLE(invoice_id bigint, invoice_number character varying, invoice_date timestamp without time zone, store_id bigint, store_name character varying, supplier_id bigint, supplier_name character varying, customer_id bigint, customer_name character varying, total_amount numeric, currency_name character varying, paid_amount numeric, debt_amount numeric, payment_status character varying, document_status character varying)
 LANGUAGE plpgsql
AS $function$
            DECLARE
                sql TEXT;
            BEGIN
                sql := format($f$
                    SELECT
                        i.id AS invoice_id,
                        i.invoice_number,
                        i.invoice_date,
                        i.store_id,
                        s.name AS store_name,
                        i.supplier_id,
                        sup.name AS supplier_name,
                        i.customer_id,
                        u.name AS customer_name,
                        i.total_amount,
                        c.name AS currency_name,

                        COALESCE(SUM(
                            CASE WHEN sm.document_type='payment'
                            THEN sm.total_sum END
                        ),0) AS paid_amount,

                        i.total_amount -
                        COALESCE(SUM(
                            CASE WHEN sm.document_type='payment'
                            THEN sm.total_sum END
                        ),0) AS debt_amount,

                        CASE
                            WHEN COALESCE(SUM(
                                CASE WHEN sm.document_type='payment'
                                THEN sm.total_sum END
                            ),0) = 0 THEN 'unpaid'::varchar

                            WHEN COALESCE(SUM(
                                CASE WHEN sm.document_type='payment'
                                THEN sm.total_sum END
                            ),0) < i.total_amount THEN 'partial'::varchar

                            ELSE 'paid'::varchar
                        END AS payment_status,

                        i.status::varchar AS document_status

                    FROM %I.invoices i

                    LEFT JOIN %I.stores s
                        ON s.id = i.store_id

                    LEFT JOIN %I.suppliers sup
                        ON sup.id = i.supplier_id
                        
                    LEFT JOIN %I.currencies c
                        ON c.id = i.currency_id

                    LEFT JOIN core.users u
                        ON u.id = i.customer_id
                        
                    LEFT JOIN %I.supplier_movements sm
                        ON sm.document_id = i.id

                    WHERE i.type = 'income'
                      AND ($1 IS NULL OR i.store_id = ANY($1))
                      AND ($2 IS NULL OR i.supplier_id = $2)
                      AND ($3 IS NULL OR i.invoice_date::date >= $3)
                      AND ($4 IS NULL OR i.invoice_date::date <= $4)

                    GROUP BY
                        i.id,
                        s.name,
                        sup.name,
                        u.name

                    ORDER BY i.invoice_number DESC
                    LIMIT $5
                    OFFSET $6

                $f$,
                    p_schema_name,
                    p_schema_name,
                    p_schema_name,
                    p_schema_name
                );

                RETURN QUERY EXECUTE sql
                USING p_store_ids, p_supplier_id, p_date_from, p_date_to, p_limit, p_offset;
            END;
            $function$
;
CREATE OR REPLACE FUNCTION core.add_money_movement(p_schema_name text, p_account_id bigint, p_document_type character varying, p_document_id bigint, p_amount numeric, p_direction smallint)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
            BEGIN
                EXECUTE format(
                    'INSERT INTO %I.money_movements
                    (account_id, document_type, document_id, amount, direction, created_at)
                    VALUES ($1, $2, $3, $4, $5, NOW())',
                    p_schema_name
                )
                USING p_account_id, p_document_type, p_document_id, p_amount, p_direction;
            END;
            $function$
;
CREATE OR REPLACE FUNCTION core.apply_act_fifo(p_schema text, p_store_id bigint, p_act_id bigint)
 RETURNS numeric
 LANGUAGE plpgsql
AS $function$
DECLARE
    act_item record;
    comp jsonb;
    v_material_id bigint;
    v_req_qty numeric(12,4);
    v_is_instrument boolean;
    b record;
    v_deduct numeric(12,4);
    v_total_fifo_cost numeric(12,4) := 0;
    v_initial_req_qty numeric(12,4);
    v_qty_deduct numeric(12,4);
    v_components_json jsonb;
BEGIN
    FOR act_item IN 
        SELECT id AS act_item_id, components 
        FROM clinic_1.act_items 
        WHERE act_id = p_act_id
    LOOP
        IF act_item.components IS NULL THEN
            CONTINUE;
        END IF;

        -- ИЗУМРУДНОЕ ИСПРАВЛЕНИЕ: распаковываем JSON-строку без внешних кавычек
        v_components_json := (act_item.components #>> '{}')::jsonb;

        IF jsonb_typeof(v_components_json) <> 'array' THEN
            CONTINUE;
        END IF;

        -- Проходим по элементам массива components
        FOR comp IN SELECT * FROM jsonb_array_elements(v_components_json)
        LOOP
            v_material_id := (comp->>'material_id')::bigint;
            v_req_qty := (comp->>'quantity')::numeric;
            v_initial_req_qty := v_req_qty;

            IF v_req_qty <= 0 OR v_material_id IS NULL THEN
                CONTINUE;
            END IF;

            -- Проверяем, инструмент ли это
            SELECT COALESCE(is_instrument, false) INTO v_is_instrument
            FROM clinic_1.materials
            WHERE id = v_material_id;

            -----------------------------------------------------------------
            -- СЦЕНАРИЙ А: ИНСТРУМЕНТ
            -----------------------------------------------------------------
            IF v_is_instrument THEN
                FOR b IN 
                    SELECT 
                        sb.id, 
                        sb.price_per_unit,
                        (sb.uses_left + COALESCE((SELECT SUM(uses_left) FROM clinic_1.store_batches WHERE parent_batch_id = sb.id), 0)) AS current_uses_left
                    FROM clinic_1.store_batches sb
                    WHERE sb.store_id = p_store_id 
                      AND sb.material_id = v_material_id
                      AND sb.parent_batch_id IS NULL
                    GROUP BY sb.id, sb.arrived_at, sb.uses_left, sb.price_per_unit
                    HAVING (sb.uses_left + COALESCE((SELECT SUM(uses_left) FROM clinic_1.store_batches WHERE parent_batch_id = sb.id), 0)) > 0
                    ORDER BY sb.arrived_at ASC, sb.id ASC
                LOOP
                    EXIT WHEN v_req_qty <= 0;
                    
                    v_deduct := LEAST(b.current_uses_left, v_req_qty);
                    
                    INSERT INTO clinic_1.store_batches (
                        store_id, material_id, invoice_id, arrived_at, 
                        qty, qty_left, fact_qty, fact_qty_left, 
                        price_per_unit, source_type, source_id, source_item_id, 
                        uses_total, uses_left, parent_batch_id
                    ) VALUES (
                        p_store_id, v_material_id, NULL, CURRENT_DATE,
                        0, 0, 0, 0,
                        b.price_per_unit, 'act_write_off', p_act_id, act_item.act_item_id,
                        NULL, -v_deduct, b.id
                    );
                    
                    PERFORM core.apply_store_movement(
                        p_schema, p_store_id, v_material_id, b.id,
                        -1, v_deduct, v_deduct,
                        'act_write_off', p_act_id, act_item.act_item_id, b.price_per_unit
                    );
                    
                    v_total_fifo_cost := v_total_fifo_cost + (v_deduct * b.price_per_unit);
                    v_req_qty := v_req_qty - v_deduct;
                END LOOP;

                IF v_req_qty > 0 THEN
                    RAISE EXCEPTION 'Недостаточно ресурса инструмента ID % (требуется: %, нехватка: %)', v_material_id, v_initial_req_qty, v_req_qty;
                END IF;

            -----------------------------------------------------------------
            -- СЦЕНАРИЙ Б: РАСХОДНИК
            -----------------------------------------------------------------
            ELSE
                FOR b IN 
                    SELECT 
                        sb.id, 
                        sb.price_per_unit,
                        (sb.fact_qty + COALESCE((SELECT SUM(fact_qty) FROM clinic_1.store_batches WHERE parent_batch_id = sb.id), 0)) AS current_fact_left,
                        (sb.qty + COALESCE((SELECT SUM(qty) FROM clinic_1.store_batches WHERE parent_batch_id = sb.id), 0)) AS current_qty_left
                    FROM clinic_1.store_batches sb
                    WHERE sb.store_id = p_store_id 
                      AND sb.material_id = v_material_id
                      AND sb.parent_batch_id IS NULL
                    GROUP BY sb.id, sb.arrived_at, sb.fact_qty, sb.qty, sb.price_per_unit
                    HAVING (sb.fact_qty + COALESCE((SELECT SUM(fact_qty) FROM clinic_1.store_batches WHERE parent_batch_id = sb.id), 0)) > 0
                    ORDER BY sb.arrived_at ASC, sb.id ASC
                LOOP
                    EXIT WHEN v_req_qty <= 0;
                    
                    v_deduct := LEAST(b.current_fact_left, v_req_qty);
                    
                    IF b.current_fact_left > 0 THEN
                        v_qty_deduct := v_deduct * (b.current_qty_left / b.current_fact_left);
                    ELSE
                        v_qty_deduct := 0;
                    END IF;
                    
                    INSERT INTO clinic_1.store_batches (
                        store_id, 
                        material_id, 
                        invoice_id, 
                        arrived_at, 
                        qty, 
                        qty_left, 
                        fact_qty, 
                        fact_qty_left, 
                        price_per_unit, 
                        source_type, 
                        source_id, 
                        source_item_id, 
                        parent_batch_id
                    ) VALUES (
                        p_store_id, 
                        v_material_id, 
                        NULL, 
                        CURRENT_DATE,
                        -v_qty_deduct, 
                        0, 
                        -v_deduct, 
                        0, 
                        b.price_per_unit, 
                        'act_write_off', 
                        p_act_id, 
                        act_item.act_item_id, 
                        b.id 
                    );
                    
                    PERFORM core.apply_store_movement(
                        p_schema, 
                        p_store_id, 
                        v_material_id, 
                        b.id, 
                        -1,          
                        v_qty_deduct,    
                        v_deduct,    
                        'act_write_off', 
                        p_act_id, 
                        act_item.act_item_id, 
                        b.price_per_unit
                    );
                    
                    v_total_fifo_cost := v_total_fifo_cost + (v_deduct * b.price_per_unit);
                    v_req_qty := v_req_qty - v_deduct;
                END LOOP;

                IF v_req_qty > 0 THEN
                    RAISE EXCEPTION 'Недостаточно остатка материала ID % на складе! Требуется: %, нехватка: %', v_material_id, v_initial_req_qty, v_req_qty;
                END IF;

            END IF;
        END LOOP;
    END LOOP;

    RETURN v_total_fifo_cost;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.apply_store_movement(p_schema text, p_store_id bigint, p_material_id bigint, p_batch_id bigint, p_direction integer, p_qty numeric, p_fact_qty numeric, p_document_type text, p_document_id bigint, p_item_id bigint, p_price_per_unit numeric, p_allow_negative boolean DEFAULT false, p_expiry_date date DEFAULT NULL::date)
 RETURNS bigint
 LANGUAGE plpgsql
AS $function$
DECLARE
    v_delta numeric;
    v_fact_delta numeric;
    v_movement_id bigint;

    v_batch record;
    v_balance record;
BEGIN

    -------------------------------------------------
    -- 1. Validation
    -------------------------------------------------

    IF p_schema IS NULL
       OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema: %', p_schema;
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace
        WHERE nspname = p_schema
    ) THEN
        RAISE EXCEPTION 'Clinic schema does not exist: %', p_schema;
    END IF;

    IF p_direction IS NULL
       OR p_direction NOT IN (1, -1)
    THEN
        RAISE EXCEPTION 'Direction must be 1 or -1';
    END IF;

    IF p_qty IS NULL
       OR p_fact_qty IS NULL
       OR p_qty < 0
       OR p_fact_qty < 0
    THEN
        RAISE EXCEPTION 'Invalid movement quantity';
    END IF;

    IF p_price_per_unit IS NULL
       OR p_price_per_unit < 0
    THEN
        RAISE EXCEPTION 'Invalid price per unit';
    END IF;

    IF p_allow_negative IS NULL THEN
        RAISE EXCEPTION 'Invalid allow_negative value';
    END IF;

    v_delta := p_qty * p_direction;
    v_fact_delta := p_fact_qty * p_direction;

    -------------------------------------------------
    -- 2. Lock and validate batch
    -------------------------------------------------

    EXECUTE format(
        'SELECT id, store_id, material_id,
                qty_left, fact_qty_left
         FROM %I.store_batches
         WHERE id = $1
         FOR UPDATE',
        p_schema
    )
    INTO v_batch
    USING p_batch_id;

    IF v_batch.id IS NULL THEN
        RAISE EXCEPTION 'Batch % does not exist', p_batch_id;
    END IF;

    IF v_batch.store_id IS DISTINCT FROM p_store_id
       OR v_batch.material_id IS DISTINCT FROM p_material_id
    THEN
        RAISE EXCEPTION
            'Batch % does not match store or material',
            p_batch_id;
    END IF;

    -------------------------------------------------
    -- 3. Check batch availability
    -------------------------------------------------

    IF NOT p_allow_negative THEN

        IF v_batch.qty_left + v_delta < 0
           OR v_batch.fact_qty_left + v_fact_delta < 0
        THEN
            RAISE EXCEPTION
                'Insufficient stock in batch %',
                p_batch_id;
        END IF;

    END IF;

    -------------------------------------------------
    -- 4. Update batch
    -------------------------------------------------

    EXECUTE format(
        'UPDATE %I.store_batches
         SET qty_left = qty_left + $1,
             fact_qty_left = fact_qty_left + $2,
             updated_at = now()
         WHERE id = $3',
        p_schema
    )
    USING
        v_delta,
        v_fact_delta,
        p_batch_id;

    -------------------------------------------------
    -- 5. Update store balance
    -------------------------------------------------

    EXECUTE format(
        'INSERT INTO %I.store_balances AS sb
            (
                store_id,
                material_id,
                qty,
                fact_qty,
                created_at,
                updated_at
            )
         VALUES ($1, $2, $3, $4, now(), now())

         ON CONFLICT (store_id, material_id)
         DO UPDATE SET
             qty = sb.qty + EXCLUDED.qty,
             fact_qty = sb.fact_qty + EXCLUDED.fact_qty,
             updated_at = now()

         RETURNING qty, fact_qty',
        p_schema
    )
    INTO v_balance
    USING
        p_store_id,
        p_material_id,
        v_delta,
        v_fact_delta;

    -------------------------------------------------
    -- 6. Check total store balance
    -------------------------------------------------

    IF NOT p_allow_negative THEN

        IF v_balance.qty < 0
           OR v_balance.fact_qty < 0
        THEN
            RAISE EXCEPTION
                'Insufficient stock: store %, material %',
                p_store_id,
                p_material_id;
        END IF;

    END IF;

    -------------------------------------------------
    -- 7. Create movement
    -------------------------------------------------

    EXECUTE format(
        'INSERT INTO %I.store_movements (
            store_id,
            material_id,
            batch_id,
            direction,
            qty,
            fact_qty,
            document_type,
            document_id,
            act_item_id,
            price_per_unit,
            expiry_date,
            created_at,
            updated_at
         )
         VALUES (
            $1, $2, $3, $4, $5, $6,
            $7, $8, $9, $10, $11,
            now(), now()
         )
         RETURNING id',
        p_schema
    )
    INTO v_movement_id
    USING
        p_store_id,
        p_material_id,
        p_batch_id,
        p_direction,
        p_qty,
        p_fact_qty,
        p_document_type,
        p_document_id,
        p_item_id,
        p_price_per_unit,
        p_expiry_date;

    RETURN v_movement_id;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.apply_store_movement(p_schema text, p_store_id bigint, p_material_id bigint, p_batch_id bigint, p_direction integer, p_qty numeric, p_fact_qty numeric, p_uses_qty numeric, p_cost_amount numeric, p_document_type text, p_document_id bigint, p_item_id bigint, p_expiry_date date)
 RETURNS bigint
 LANGUAGE plpgsql
AS $function$
DECLARE
    v_batch record;
    v_balance record;

    v_qty_delta numeric;
    v_fact_delta numeric;
    v_uses_delta numeric;
    v_cost_delta numeric;

    v_qty_left numeric;
    v_fact_qty_left numeric;
    v_uses_left numeric;
    v_cost_left numeric;

    v_movement_id bigint;
BEGIN
    --------------------------------------------------
    -- 1. Validate schema
    --------------------------------------------------

    IF p_schema IS NULL
       OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION
            'Invalid clinic schema: %', p_schema;
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace
        WHERE nspname = p_schema
    ) THEN
        RAISE EXCEPTION
            'Clinic schema does not exist: %', p_schema;
    END IF;

    --------------------------------------------------
    -- 2. Validate movement
    --------------------------------------------------

    IF p_direction IS NULL
       OR p_direction NOT IN (-1, 1)
    THEN
        RAISE EXCEPTION 'Invalid movement direction';
    END IF;

    IF p_qty IS NULL
       OR p_fact_qty IS NULL
       OR p_uses_qty IS NULL
       OR p_cost_amount IS NULL
    THEN
        RAISE EXCEPTION 'Movement values cannot be NULL';
    END IF;

    IF EXISTS (
        SELECT 1
        FROM unnest(ARRAY[
            p_qty,
            p_fact_qty,
            p_uses_qty,
            p_cost_amount
        ]) AS x(value)
        WHERE x.value::text IN (
            'NaN', 'Infinity', '-Infinity'
        )
        OR x.value < 0
    ) THEN
        RAISE EXCEPTION 'Invalid movement values';
    END IF;

    IF p_qty <> ROUND(p_qty, 4)
       OR p_fact_qty <> ROUND(p_fact_qty, 4)
       OR p_uses_qty <> ROUND(p_uses_qty, 4)
       OR p_cost_amount <> ROUND(p_cost_amount, 2)
    THEN
        RAISE EXCEPTION 'Invalid movement precision';
    END IF;

    IF p_qty = 0
       AND p_fact_qty = 0
       AND p_uses_qty = 0
    THEN
        RAISE EXCEPTION 'Empty stock movement';
    END IF;

    IF p_document_type IS NULL
       OR BTRIM(p_document_type) = ''
       OR p_document_id IS NULL
       OR p_item_id IS NULL
    THEN
        RAISE EXCEPTION 'Invalid movement document';
    END IF;

    --------------------------------------------------
    -- 3. Lock batch
    --------------------------------------------------

    EXECUTE format(
        'SELECT *
         FROM %I.store_batches
         WHERE id = $1
         FOR UPDATE',
        p_schema
    )
    INTO v_batch
    USING p_batch_id;

    IF v_batch.id IS NULL THEN
        RAISE EXCEPTION
            'Batch % does not exist', p_batch_id;
    END IF;

    IF v_batch.store_id IS DISTINCT FROM p_store_id
       OR v_batch.material_id
          IS DISTINCT FROM p_material_id
    THEN
        RAISE EXCEPTION
            'Batch % does not match store or material',
            p_batch_id;
    END IF;

    IF v_batch.cost_total IS NULL
       OR v_batch.cost_left IS NULL
    THEN
        RAISE EXCEPTION
            'Batch % has no initialized cost',
            p_batch_id;
    END IF;

    IF p_expiry_date IS DISTINCT FROM v_batch.expiry_date
    THEN
        RAISE EXCEPTION
            'Movement expiry date does not match batch';
    END IF;

    --------------------------------------------------
    -- 4. Validate instrument resource
    --------------------------------------------------

    IF v_batch.uses_total IS NULL THEN

        IF p_uses_qty <> 0 THEN
            RAISE EXCEPTION
                'Consumable cannot have resource movement';
        END IF;

        IF v_batch.uses_left IS NOT NULL THEN
            RAISE EXCEPTION 'Invalid batch resource';
        END IF;

    ELSE

        IF v_batch.uses_total <= 0
           OR v_batch.uses_left IS NULL
           OR v_batch.fact_qty <> 1
        THEN
            RAISE EXCEPTION
                'Invalid individual instrument batch';
        END IF;

        IF p_uses_qty <> TRUNC(p_uses_qty)
           OR p_fact_qty <> TRUNC(p_fact_qty)
        THEN
            RAISE EXCEPTION
                'Instrument movement must be integer';
        END IF;

    END IF;

    --------------------------------------------------
    -- 5. Calculate deltas
    --------------------------------------------------

    v_qty_delta := p_qty * p_direction;
    v_fact_delta := p_fact_qty * p_direction;
    v_uses_delta := p_uses_qty * p_direction;
    v_cost_delta := p_cost_amount * p_direction;

    v_qty_left :=
        v_batch.qty_left + v_qty_delta;

    v_fact_qty_left :=
        v_batch.fact_qty_left + v_fact_delta;

    v_cost_left :=
        v_batch.cost_left + v_cost_delta;

    IF v_batch.uses_total IS NOT NULL THEN
        v_uses_left :=
            v_batch.uses_left + v_uses_delta;
    ELSE
        v_uses_left := NULL;
    END IF;

    --------------------------------------------------
    -- 6. Prevent negative balances
    --------------------------------------------------

    IF v_qty_left < 0
       OR v_fact_qty_left < 0
       OR v_cost_left < 0
       OR COALESCE(v_uses_left, 0) < 0
    THEN
        RAISE EXCEPTION
            'Insufficient balance in batch %',
            p_batch_id;
    END IF;

    --------------------------------------------------
    -- 7. Prevent exceeding initial batch values
    --------------------------------------------------

    IF v_qty_left > v_batch.qty
       OR v_fact_qty_left > v_batch.fact_qty
       OR v_cost_left > v_batch.cost_total
       OR (
           v_batch.uses_total IS NOT NULL
           AND v_uses_left > v_batch.uses_total
       )
    THEN
        RAISE EXCEPTION
            'Batch % exceeds initial values',
            p_batch_id;
    END IF;

    --------------------------------------------------
    -- 8. Validate final batch state
    --------------------------------------------------

    IF v_batch.uses_total IS NOT NULL THEN

        IF v_uses_left = 0
           AND (
               v_fact_qty_left <> 0
               OR v_qty_left <> 0
               OR v_cost_left <> 0
           )
        THEN
            RAISE EXCEPTION
                'Exhausted instrument must be fully written off';
        END IF;

        IF v_uses_left > 0
           AND v_fact_qty_left <> 1
        THEN
            RAISE EXCEPTION
                'Instrument with remaining resource must exist';
        END IF;

    ELSE

        IF v_fact_qty_left = 0
           AND (
               v_qty_left <> 0
               OR v_cost_left <> 0
           )
        THEN
            RAISE EXCEPTION
                'Exhausted consumable must be fully written off';
        END IF;

    END IF;

    --------------------------------------------------
    -- 9. Update batch
    --------------------------------------------------

    EXECUTE format(
        'UPDATE %I.store_batches
         SET qty_left = $1,
             fact_qty_left = $2,
             uses_left = $3,
             cost_left = $4,
             updated_at = now()
         WHERE id = $5',
        p_schema
    )
    USING
        v_qty_left,
        v_fact_qty_left,
        v_uses_left,
        v_cost_left,
        p_batch_id;

    --------------------------------------------------
    -- 10. Ensure aggregate balance exists
    --------------------------------------------------

    EXECUTE format(
        'INSERT INTO %I.store_balances (
            store_id,
            material_id,
            qty,
            fact_qty,
            created_at,
            updated_at
         )
         VALUES ($1, $2, 0, 0, now(), now())
         ON CONFLICT (store_id, material_id)
         DO NOTHING',
        p_schema
    )
    USING p_store_id, p_material_id;

    --------------------------------------------------
    -- 11. Update aggregate balance
    --------------------------------------------------

    EXECUTE format(
        'UPDATE %I.store_balances
         SET qty = qty + $1,
             fact_qty = fact_qty + $2,
             updated_at = now()
         WHERE store_id = $3
           AND material_id = $4
         RETURNING qty, fact_qty',
        p_schema
    )
    INTO v_balance
    USING
        v_qty_delta,
        v_fact_delta,
        p_store_id,
        p_material_id;

    IF v_balance.qty < 0
       OR v_balance.fact_qty < 0
    THEN
        RAISE EXCEPTION
            'Insufficient aggregate stock balance';
    END IF;

    --------------------------------------------------
    -- 12. Register movement
    --------------------------------------------------

    EXECUTE format(
        'INSERT INTO %I.store_movements (
            store_id,
            material_id,
            batch_id,
            direction,
            qty,
            fact_qty,
            uses_qty,
            cost_amount,
            document_type,
            document_id,
            act_item_id,
            price_per_unit,
            expiry_date,
            created_at,
            updated_at
         )
         VALUES (
            $1, $2, $3, $4,
            $5, $6, $7, $8,
            $9, $10, $11, $12,
            $13, now(), now()
         )
         RETURNING id',
        p_schema
    )
    INTO v_movement_id
    USING
        p_store_id,
        p_material_id,
        p_batch_id,
        p_direction,
        p_qty,
        p_fact_qty,
        p_uses_qty,
        p_cost_amount,
        p_document_type,
        p_document_id,
        p_item_id,
        v_batch.price_per_unit,
        v_batch.expiry_date;

    RETURN v_movement_id;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.balance_by_filial(p_schema text, p_patient_id bigint DEFAULT NULL::bigint, p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date)
 RETURNS TABLE(filial_id bigint, charged numeric, paid numeric, balance numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
            DECLARE
                sql TEXT;
            BEGIN
                sql := format($f$
                    SELECT
                        a.filial_id,
                        COALESCE(SUM(a.total_amount), 0) AS charged,
                        COALESCE(SUM(p.amount), 0)       AS paid,
                        COALESCE(SUM(a.total_amount), 0)
                          - COALESCE(SUM(p.amount), 0)   AS balance
                    FROM %I.acts a
                    LEFT JOIN %I.payments p
                        ON p.patient_id = a.patient_id
                       AND (p.act_id = a.id OR p.act_id IS NULL)
                    WHERE
                        ($1 IS NULL OR a.patient_id = $1)
                    AND ($2 IS NULL OR a.act_date >= $2)
                    AND ($3 IS NULL OR a.act_date <= $3)
                    GROUP BY a.filial_id
                    ORDER BY a.filial_id
                $f$, p_schema, p_schema);

                RETURN QUERY EXECUTE sql
                    USING p_patient_id, p_date_from, p_date_to;
            END;
            $function$
;
CREATE OR REPLACE FUNCTION core.balance_documents(p_schema text, p_patient_id bigint DEFAULT NULL::bigint, p_filial_id bigint DEFAULT NULL::bigint)
 RETURNS TABLE(document_type text, document_id bigint, document_number text, document_date date, patient_id bigint, patient_name text, filial_id bigint, amount numeric, direction text, running_balance numeric)
 LANGUAGE plpgsql
AS $function$
BEGIN
    RETURN QUERY EXECUTE format($sql$
        WITH all_docs AS (

            /* ======================
               АКТЫ (debit)
               ====================== */
            SELECT
                'act'::text                     AS document_type,
                a.id                            AS document_id,
                a.act_number::text              AS document_number,
                a.act_date::date                AS document_date,
                a.patient_id,
                (u.last_name || ' ' || u.first_name)::text
                                                AS patient_name,
                a.filial_id,
                a.total_amount                  AS amount,
                'debit'::text                   AS direction
            FROM %I.acts a
            JOIN %I.patients pt ON pt.id = a.patient_id
            JOIN core.users u   ON u.id = pt.user_id
            WHERE (%L IS NULL OR a.patient_id = %L)
              AND (%L IS NULL OR a.filial_id  = %L)

            UNION ALL

            /* ======================
               ПЛАТЕЖИ (credit)
               ====================== */
            SELECT
                'payment'::text                 AS document_type,
                p.id                            AS document_id,
                p.payment_number::text          AS document_number,
                p.payment_date::date            AS document_date,
                p.patient_id,
                (u.last_name || ' ' || u.first_name)::text
                                                AS patient_name,
                p.filial_id,
                p.amount                        AS amount,
                'credit'::text                  AS direction
            FROM %I.payments p
            JOIN %I.patients pt ON pt.id = p.patient_id
            JOIN core.users u   ON u.id = pt.user_id
            WHERE (%L IS NULL OR p.patient_id = %L)
              AND (%L IS NULL OR p.filial_id  = %L)
        )

        SELECT
            document_type,
            document_id,
            document_number,
            document_date,
            patient_id,
            patient_name,
            filial_id,
            amount,
            direction,

            /* ======================
               RUNNING BALANCE
               ====================== */
            SUM(
                CASE
                    WHEN direction = 'credit' THEN amount
                    ELSE -amount
                END
            ) OVER (
                PARTITION BY patient_id
                ORDER BY
                    document_date,
                    CASE direction
                        WHEN 'debit'  THEN 1
                        WHEN 'credit' THEN 2
                    END,
                    document_id
                ROWS UNBOUNDED PRECEDING
            ) AS running_balance

        FROM all_docs

        ORDER BY
            patient_id,
            document_date,
            CASE direction
                WHEN 'debit'  THEN 1
                WHEN 'credit' THEN 2
            END,
            document_id
    $sql$,
        /* acts */
        p_schema, p_schema,
        p_patient_id, p_patient_id,
        p_filial_id,  p_filial_id,
        /* payments */
        p_schema, p_schema,
        p_patient_id, p_patient_id,
        p_filial_id,  p_filial_id
    );
END;
$function$
;
CREATE OR REPLACE FUNCTION core.balance_summary(p_schema text, p_patient_id bigint DEFAULT NULL::bigint, p_filial_id bigint DEFAULT NULL::bigint, p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date)
 RETURNS TABLE(charged numeric, paid numeric, balance numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
DECLARE
    sql TEXT;
BEGIN
    sql := format($f$
        SELECT
            COALESCE(SUM(a.total_amount), 0) AS charged,
            COALESCE(SUM(p.amount), 0)       AS paid,
            COALESCE(SUM(a.total_amount), 0)
              - COALESCE(SUM(p.amount), 0)   AS balance
        FROM %I.acts a
        LEFT JOIN %I.payments p
            ON p.patient_id = a.patient_id
           AND (p.act_id = a.id OR p.act_id IS NULL)
        WHERE
            ($1 IS NULL OR a.patient_id = $1)
        AND ($2 IS NULL OR a.filial_id = $2)
        AND ($3 IS NULL OR a.act_date >= $3)
        AND ($4 IS NULL OR a.act_date <= $4)
    $f$, p_schema, p_schema);

    RETURN QUERY EXECUTE sql
        USING p_patient_id, p_filial_id, p_date_from, p_date_to;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.create_batch_and_move(p_schema text, p_store_id bigint, p_material_id bigint, p_document_id bigint, p_item_id bigint, p_date timestamp without time zone, p_qty numeric, p_fact_qty numeric, p_price numeric, p_doc_type text)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
    v_batch_id bigint;
BEGIN
    -------------------------------------------------
    -- 1️⃣ create batch
    -------------------------------------------------
    EXECUTE format(
        'INSERT INTO %I.store_batches
        (store_id, material_id, invoice_id, arrived_at,
         qty, qty_left, fact_qty, fact_qty_left,
         price_per_unit, source_type, source_id, source_item_id)
         VALUES ($1,$2,$3,$4,$5,$5,$6,$6,$7,$8,$3,$9)
         RETURNING id',
        p_schema
    )
    INTO v_batch_id
    USING
        p_store_id,
        p_material_id,
        p_document_id,
        p_date,
        p_qty,
        p_fact_qty,
        p_price,
        p_doc_type,
        p_item_id;

    -------------------------------------------------
    -- 2️⃣ movement
    -------------------------------------------------
    PERFORM core.apply_store_movement(
        p_schema,
        p_store_id,
        p_material_id,
        v_batch_id,
        1,              -- приход
        p_qty,
        p_fact_qty,
        p_doc_type,
        p_document_id,
        p_item_id,
        p_price
    );
END;
$function$
;
CREATE OR REPLACE FUNCTION core.find_user_by_email(_user_email text, _is_deleted boolean DEFAULT false, _period_plus text DEFAULT '3 hours'::text)
 RETURNS TABLE(id integer, role_id integer, email character varying, password text, salt character varying, expired_at timestamp without time zone, diff boolean)
 LANGUAGE plpgsql
AS $function$
BEGIN

    RETURN QUERY
        SELECT
            users.id,
            users.role_id,
            users.email,
            users.password,
            users.salt,
            users.expired_at,
            users.expired_at >= NOW() as diff
        FROM
            data.users
        WHERE TRUE
            AND (data.users.email = _user_email)
--            AND (users.expired_at >= NOW())

        ORDER BY users.id DESC
    ;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_critical_stock_report(p_schema text, p_store_id bigint)
 RETURNS TABLE(material_id bigint, material_name text, is_instrument boolean, unit_name text, weight_unit_name text, qty numeric, fact_qty numeric, uses_left numeric, available_qty numeric, available_fact_qty numeric, available_uses_left numeric, min_qty numeric, min_fact_qty numeric, min_uses_left numeric, analysis_days integer, lead_time_days integer, safety_days integer, period_consumption numeric, period_losses numeric, avg_daily_consumption numeric, avg_daily_losses numeric, forecast_stock numeric, reorder_point numeric, days_remaining numeric, estimated_stockout_date date, recommended_order_date date, status text)
 LANGUAGE plpgsql
 STABLE
AS $function$
BEGIN
    IF p_schema IS NULL
        OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema';
    END IF;
    IF p_store_id IS NULL OR p_store_id <= 0 THEN
        RAISE EXCEPTION 'Invalid store id';
    END IF;
    RETURN QUERY EXECUTE format($sql$
        WITH received_materials AS (
            SELECT DISTINCT sm.store_id, sm.material_id
            FROM %1$I.store_movements sm
            WHERE sm.store_id = $1
              AND sm.direction = 1
        ),
        settings AS (
            SELECT
                rm.store_id,
                rm.material_id,
                sms.min_qty,
                sms.min_fact_qty,
                sms.min_uses_left,
                COALESCE(sms.analysis_days, 30) AS analysis_days,
                COALESCE(sms.lead_time_days, 7) AS lead_time_days,
                COALESCE(sms.safety_days, 3) AS safety_days,
                m.name::text AS material_name,
                m.is_instrument,
                u.name::text AS unit_name,
                wu.name::text AS weight_unit_name
            FROM received_materials rm
            JOIN %1$I.materials m
                ON m.id = rm.material_id
            LEFT JOIN %1$I.store_material_settings sms
                ON sms.store_id = rm.store_id
               AND sms.material_id = rm.material_id
            LEFT JOIN %1$I.units u
                ON u.id = m.unit_id
            LEFT JOIN %1$I.units wu
                ON wu.id = m.weightunit_id
            WHERE COALESCE(sms.is_monitored, true)
        ),
        batch_stock AS (
            SELECT
                sb.material_id,
                COALESCE(
                    SUM(sb.uses_left), 0
                ) AS uses_left,
                COALESCE(
                    SUM(sb.qty_left) FILTER (
                        WHERE sb.expiry_date IS NULL
                           OR sb.expiry_date >= CURRENT_DATE
                    ), 0
                ) AS available_qty,
                COALESCE(
                    SUM(sb.fact_qty_left) FILTER (
                        WHERE sb.expiry_date IS NULL
                           OR sb.expiry_date >= CURRENT_DATE
                    ), 0
                ) AS available_fact_qty,
                COALESCE(
                    SUM(sb.uses_left) FILTER (
                        WHERE sb.expiry_date IS NULL
                           OR sb.expiry_date >= CURRENT_DATE
                    ), 0
                ) AS available_uses_left
            FROM %1$I.store_batches sb
            JOIN settings s
                ON s.store_id = sb.store_id
               AND s.material_id = sb.material_id
            GROUP BY sb.material_id
        ),
        movement_data AS (
            SELECT
                sm.material_id,
                CASE
                    WHEN s.is_instrument
                        THEN sm.uses_qty
                    ELSE sm.fact_qty
                END AS movement_amount,
                CASE
                    WHEN EXISTS (
                        SELECT 1
                        FROM %1$I.act_material_financials amf
                        WHERE amf.movement_id = sm.id
                          AND amf.operation = 'write_off'
                    ) THEN 'write_off'
                    WHEN EXISTS (
                        SELECT 1
                        FROM %1$I.act_material_financials amf
                        WHERE amf.movement_id = sm.id
                          AND amf.operation = 'consume'
                    ) THEN 'consume'
                    ELSE 'unknown'
                END AS operation
            FROM %1$I.store_movements sm
            JOIN settings s
                ON s.store_id = sm.store_id
               AND s.material_id = sm.material_id
            WHERE sm.direction = -1
              AND sm.document_type = 'act'
              AND sm.created_at >=
                  CURRENT_DATE - (s.analysis_days - 1)
              AND sm.created_at < CURRENT_DATE + 1
        ),
        movement_totals AS (
            SELECT
                md.material_id,
                COALESCE(
                    SUM(md.movement_amount) FILTER (
                        WHERE md.operation = 'consume'
                    ), 0
                ) AS period_consumption,
                COALESCE(
                    SUM(md.movement_amount) FILTER (
                        WHERE md.operation = 'write_off'
                    ), 0
                ) AS period_losses
            FROM movement_data md
            GROUP BY md.material_id
        ),
        stock_data AS (
            SELECT
                s.material_id,
                s.material_name,
                s.is_instrument,
                s.unit_name,
                s.weight_unit_name,
                COALESCE(b.qty, 0) AS qty,
                COALESCE(b.fact_qty, 0) AS fact_qty,
                COALESCE(bs.uses_left, 0) AS uses_left,
                COALESCE(bs.available_qty, 0)
                    AS available_qty,
                COALESCE(bs.available_fact_qty, 0)
                    AS available_fact_qty,
                COALESCE(bs.available_uses_left, 0)
                    AS available_uses_left,
                s.min_qty,
                s.min_fact_qty,
                s.min_uses_left,
                s.analysis_days,
                s.lead_time_days,
                s.safety_days,
                COALESCE(mt.period_consumption, 0)
                    AS period_consumption,
                COALESCE(mt.period_losses, 0)
                    AS period_losses
            FROM settings s
            LEFT JOIN %1$I.store_balances b
                ON b.store_id = s.store_id
               AND b.material_id = s.material_id
            LEFT JOIN batch_stock bs
                ON bs.material_id = s.material_id
            LEFT JOIN movement_totals mt
                ON mt.material_id = s.material_id
        ),
        metrics AS (
            SELECT
                sd.*,
                sd.period_consumption / sd.analysis_days
                    AS avg_daily_consumption,
                sd.period_losses / sd.analysis_days
                    AS avg_daily_losses,
                CASE
                    WHEN sd.is_instrument
                        THEN sd.available_uses_left
                    ELSE sd.available_fact_qty
                END AS forecast_stock
            FROM stock_data sd
        ),
        forecast AS (
            SELECT
                m.*,
                CASE
                    WHEN m.avg_daily_consumption > 0
                    THEN CASE
                        WHEN m.is_instrument THEN COALESCE(m.min_uses_left, 0)
                        ELSE COALESCE(m.min_fact_qty, 0)
                    END + m.avg_daily_consumption
                        * (m.lead_time_days + m.safety_days)
                    ELSE NULL
                END AS reorder_point,
                CASE
                    WHEN m.forecast_stock <= 0 THEN 0::numeric
                    ELSE m.forecast_stock
                        / NULLIF(m.avg_daily_consumption, 0)
                END AS days_remaining
            FROM metrics m
        )
        SELECT
            f.material_id,
            f.material_name,
            f.is_instrument,
            f.unit_name,
            f.weight_unit_name,
            f.qty,
            f.fact_qty,
            f.uses_left,
            f.available_qty,
            f.available_fact_qty,
            f.available_uses_left,
            f.min_qty,
            f.min_fact_qty,
            f.min_uses_left,
            f.analysis_days,
            f.lead_time_days,
            f.safety_days,
            f.period_consumption,
            f.period_losses,
            ROUND(f.avg_daily_consumption, 6),
            ROUND(f.avg_daily_losses, 6),
            f.forecast_stock,
            ROUND(f.reorder_point, 4),
            ROUND(f.days_remaining, 2),
            CASE
                WHEN f.days_remaining BETWEEN 0 AND 36500
                THEN CURRENT_DATE
                    + FLOOR(f.days_remaining)::integer
                ELSE NULL
            END AS estimated_stockout_date,
            CASE
                WHEN f.forecast_stock <= 0 THEN CURRENT_DATE
                WHEN (f.min_qty IS NOT NULL AND f.available_qty <= f.min_qty)
                  OR (f.min_fact_qty IS NOT NULL AND f.available_fact_qty <= f.min_fact_qty)
                  OR (f.is_instrument AND f.min_uses_left IS NOT NULL
                      AND f.available_uses_left <= f.min_uses_left)
                    THEN CURRENT_DATE
                WHEN f.avg_daily_consumption > 0
                  AND f.forecast_stock <= f.reorder_point THEN CURRENT_DATE
                WHEN (f.forecast_stock - f.reorder_point)
                     / NULLIF(f.avg_daily_consumption, 0) BETWEEN 0 AND 36500
                    THEN CURRENT_DATE + FLOOR(
                        (f.forecast_stock - CASE
                            WHEN f.is_instrument THEN COALESCE(f.min_uses_left, 0)
                            ELSE COALESCE(f.min_fact_qty, 0)
                        END) * f.analysis_days / NULLIF(f.period_consumption, 0)
                        - f.lead_time_days - f.safety_days
                    )::integer
                ELSE NULL
            END AS recommended_order_date,
            CASE
                WHEN f.forecast_stock <= 0
                    THEN 'out_of_stock'
                WHEN (
                    f.min_qty IS NOT NULL
                    AND f.available_qty <= f.min_qty
                ) OR (
                    f.min_fact_qty IS NOT NULL
                    AND f.available_fact_qty <= f.min_fact_qty
                ) OR (
                    f.is_instrument
                    AND f.min_uses_left IS NOT NULL
                    AND f.available_uses_left <= f.min_uses_left
                )
                    THEN 'critical'
                WHEN f.avg_daily_consumption > 0
                    AND f.forecast_stock <= f.reorder_point
                    THEN 'reorder'
                WHEN f.avg_daily_consumption <= 0
                    THEN 'insufficient_data'
                ELSE 'sufficient'
            END::text AS status
        FROM forecast f
        ORDER BY
            CASE
                WHEN f.forecast_stock <= 0 THEN 1
                WHEN (
                    f.min_qty IS NOT NULL
                    AND f.available_qty <= f.min_qty
                ) OR (
                    f.min_fact_qty IS NOT NULL
                    AND f.available_fact_qty <= f.min_fact_qty
                ) OR (
                    f.is_instrument
                    AND f.min_uses_left IS NOT NULL
                    AND f.available_uses_left <= f.min_uses_left
                ) THEN 2
                WHEN f.avg_daily_consumption > 0
                    AND f.forecast_stock <= f.reorder_point
                    THEN 3
                WHEN f.avg_daily_consumption <= 0 THEN 4
                ELSE 5
            END,
            f.material_name,
            f.material_id
    $sql$, p_schema)
    USING p_store_id;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_income_invoices_by_clinic(p_schema_name text, p_store_ids bigint[] DEFAULT NULL::bigint[], p_supplier_id bigint DEFAULT NULL::bigint, p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date, p_search text DEFAULT NULL::text, p_payment_status text DEFAULT NULL::text, p_limit integer DEFAULT 50, p_offset integer DEFAULT 0)
 RETURNS TABLE(invoice_id bigint, invoice_number character varying, ttn character varying, invoice_date timestamp without time zone, store_id bigint, store_name character varying, supplier_id bigint, supplier_name character varying, customer_id bigint, customer_name character varying, total_amount numeric, currency_name character varying, paid_amount numeric, debt_amount numeric, payment_status character varying, document_status character varying, total_tax numeric, tax_name character varying, supplier_edrpou character varying, supplier_bank_number character varying, currency_id bigint)
 LANGUAGE plpgsql
AS $function$
BEGIN
    RETURN QUERY EXECUTE format('
        SELECT
            i.id AS invoice_id,
            i.invoice_number,
            i.ttn,
            i.invoice_date,
            i.store_id,
            s.name AS store_name,
            i.supplier_id,
            sup.name AS supplier_name,
            i.customer_id,
            u.name AS customer_name,
            i.total_amount,
            c.name AS currency_name,
            COALESCE(p.paid_amount, 0)::numeric AS paid_amount,
            (i.total_amount - COALESCE(p.paid_amount, 0))::numeric AS debt_amount,
            CASE
                WHEN COALESCE(p.paid_amount, 0) = 0 THEN ''unpaid''::varchar
                WHEN COALESCE(p.paid_amount, 0) < i.total_amount THEN ''partial''::varchar
                ELSE ''paid''::varchar
            END AS payment_status,
            i.status::varchar AS document_status,
            COALESCE(i.total_tax, 0)::numeric AS total_tax,
            t.name AS tax_name,
            sup.edrpou AS supplier_edrpou,
            sup.bank_number as supplier_bank_number,
            i.currency_id
        FROM %I.invoices i
        LEFT JOIN %I.stores s ON s.id = i.store_id
        LEFT JOIN %I.suppliers sup ON sup.id = i.supplier_id
        LEFT JOIN %I.currencies c ON c.id = i.currency_id
        LEFT JOIN core.users u ON u.id = i.customer_id
        LEFT JOIN %I.taxes t ON t.id = i.tax_id::bigint
        LEFT JOIN (
            SELECT document_id, SUM(total_sum)::numeric AS paid_amount
            FROM %I.supplier_movements
            WHERE document_type = ''payment''
            GROUP BY document_id
        ) p ON p.document_id = i.id
        WHERE i.type = ''income''
          AND ($1 IS NULL OR i.store_id = ANY($1))
          AND ($2 IS NULL OR i.supplier_id = $2)
          AND ($3 IS NULL OR i.invoice_date::date >= $3)
          AND ($4 IS NULL OR i.invoice_date::date <= $4)
          AND ($5 IS NULL OR (
              i.invoice_number ILIKE ''%%'' || $5 || ''%%''
              OR i.ttn ILIKE ''%%'' || $5 || ''%%''
              OR i.total_amount::text ILIKE ''%%'' || $5 || ''%%''
          ))
          AND ($6 IS NULL OR (
              CASE
                  WHEN COALESCE(p.paid_amount, 0) = 0 THEN ''unpaid''
                  WHEN COALESCE(p.paid_amount, 0) < i.total_amount THEN ''partial''
                  ELSE ''paid''
              END
          ) = $6)
        ORDER BY i.invoice_date DESC
        LIMIT $7
        OFFSET $8
    ', p_schema_name, p_schema_name, p_schema_name, p_schema_name, p_schema_name, p_schema_name)
    USING p_store_ids, p_supplier_id, p_date_from, p_date_to, p_search, p_payment_status, p_limit, p_offset;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_instrument_resource_status(p_qty_left numeric, p_uses_total numeric, p_uses_left numeric)
 RETURNS text
 LANGUAGE sql
 IMMUTABLE PARALLEL SAFE
AS $function$

        SELECT CASE

            WHEN p_qty_left IS NULL
                OR p_uses_total IS NULL
                OR p_uses_left IS NULL
                OR p_qty_left < 0
                OR p_uses_total <= 0
                OR p_uses_left < 0
                OR p_uses_left > p_uses_total
            THEN 'unknown'

            WHEN p_uses_left = 0
                AND p_qty_left = 0
            THEN 'depleted'

            WHEN p_qty_left = 0
                OR p_uses_left = 0
            THEN 'unknown'

            WHEN p_uses_left = p_uses_total
            THEN 'new'

            WHEN p_uses_left * 100 <= p_uses_total * 20
            THEN 'low_resource'

            ELSE 'working'

        END;

    $function$
;
CREATE OR REPLACE FUNCTION core.get_money_in_by_clinic(p_schema_name text, p_payment_method_id bigint DEFAULT NULL::bigint, p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date, p_limit integer DEFAULT 50, p_offset integer DEFAULT 0)
 RETURNS TABLE(id bigint, document_number character varying, document_date date, payment_method_id bigint, payment_method_name character varying, amount numeric, currency_id bigint, currency_name character varying, created_by character varying, comment text, status character varying, created_by_id integer)
 LANGUAGE plpgsql
AS $function$
            DECLARE
                sql TEXT;
            BEGIN
            
                sql := format($f$
                    SELECT
                        m.id,
                        m.document_number,
                        m.document_date,
                        m.account_id,
                        pm.name AS payment_method_name,
                        m.amount,
                        m.currency_id,
                        c.name AS currency_name,
                        u.name AS created_by,
                        m.comment,
                        m.status,
                        u.id AS created_by_id 
                    FROM %I.money_in m
                    LEFT JOIN %I.payment_methods pm ON pm.id = m.account_id
                    LEFT JOIN %I.currencies c ON c.id = m.currency_id
                    LEFT JOIN core.users u ON u.id = m.customer_id
                    WHERE
                        ($1 IS NULL OR m.account_id = $1)
                        AND ($2 IS NULL OR m.document_date >= $2)
                        AND ($3 IS NULL OR m.document_date <= $3)
                    ORDER BY m.document_date DESC, m.id DESC
                    LIMIT $4
                    OFFSET $5
                $f$, p_schema_name, p_schema_name, p_schema_name);
            
                RETURN QUERY EXECUTE sql
                USING p_payment_method_id, p_date_from, p_date_to, p_limit, p_offset;
            
            END;
            
$function$
;
CREATE OR REPLACE FUNCTION core.get_money_out_by_clinic(p_schema_name text, p_payment_method_id bigint DEFAULT NULL::bigint, p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date, p_limit integer DEFAULT 50, p_offset integer DEFAULT 0)
 RETURNS TABLE(id bigint, document_number character varying, document_date date, payment_method_id bigint, payment_method_name character varying, amount numeric, currency_id bigint, currency_name character varying, created_by character varying, comment text, status character varying)
 LANGUAGE plpgsql
AS $function$
            DECLARE
                sql TEXT;
            BEGIN
            
                sql := format($f$
                    SELECT
                        m.id,
                        m.document_number,
                        m.document_date,
                        m.account_id,
                        pm.name AS payment_method_name,
                        m.amount,
                        m.currency_id,
                        c.name AS currency_name,
                        u.name AS created_by,
                        m.comment,
                        m.status
                    FROM %I.money_out m
                    LEFT JOIN %I.payment_methods pm ON pm.id = m.account_id
                    LEFT JOIN %I.currencies c ON c.id = m.currency_id
                    LEFT JOIN core.users u ON u.id = m.customer_id
                    WHERE
                        ($1 IS NULL OR m.account_id = $1)
                        AND ($2 IS NULL OR m.document_date >= $2)
                        AND ($3 IS NULL OR m.document_date <= $3)
                    ORDER BY m.document_date DESC, m.id DESC
                    LIMIT $4
                    OFFSET $5
                $f$, p_schema_name, p_schema_name, p_schema_name);
            
                RETURN QUERY EXECUTE sql
                USING p_payment_method_id, p_date_from, p_date_to, p_limit, p_offset;
            
            END;
            $function$
;
CREATE OR REPLACE FUNCTION core.get_store_1c_report(p_schema text, p_store_id bigint DEFAULT NULL::bigint, p_start_date timestamp without time zone DEFAULT NULL::timestamp without time zone, p_end_date timestamp without time zone DEFAULT NULL::timestamp without time zone)
 RETURNS TABLE(movement_id bigint, document_type character varying, document_id bigint, store_id bigint, supplier_id bigint, material_id bigint, material_name character varying, qty numeric, fact_qty numeric, price_per_unit numeric, batch_date timestamp without time zone, movement_date timestamp without time zone)
 LANGUAGE plpgsql
AS $function$
            BEGIN
                RETURN QUERY EXECUTE format(
                    'SELECT
                        sm.id AS movement_id,
                        sm.document_type,
                        sm.document_id,
                        sm.store_id,
                        sb.supplier_id,
                        sm.material_id,
                        m.name AS material_name,
                        sm.qty,
                        sm.fact_qty,
                        sm.price_per_unit,
                        sb.arrived_at::timestamp AS batch_date,
                        sm.created_at AS movement_date
                    FROM %I.store_movements sm
                    JOIN %I.store_batches sb ON sb.id = sm.batch_id
                    JOIN %I.materials m ON m.id = sm.material_id
                    WHERE 1=1
                        %s
                        %s
                        %s
                    ORDER BY sm.created_at',
                    p_schema,
                    p_schema,
                    p_schema,
                    CASE WHEN p_store_id IS NOT NULL THEN ' AND sm.store_id = ' || p_store_id ELSE '' END,
                    CASE WHEN p_start_date IS NOT NULL THEN ' AND sm.created_at >= ' || quote_literal(p_start_date) ELSE '' END,
                    CASE WHEN p_end_date IS NOT NULL THEN ' AND sm.created_at <= ' || quote_literal(p_end_date) ELSE '' END
                );
            END;
            $function$
;
CREATE OR REPLACE FUNCTION core.get_store_balances(p_schema text, p_store_id bigint)
 RETURNS TABLE(store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, is_instrument boolean, qty numeric, fact_qty numeric, unit_name text, weight_unit_name text, uses_left numeric, cost_left numeric, batches_count bigint)
 LANGUAGE plpgsql
 STABLE
AS $function$
BEGIN

    RETURN QUERY EXECUTE format($sql$

        WITH batch_totals AS (
            SELECT
                b.material_id,
                SUM(b.uses_left) AS uses_left,
                SUM(b.cost_left) AS cost_left,
                COUNT(*) FILTER (
                    WHERE b.qty_left > 0
                       OR b.fact_qty_left > 0
                       OR b.uses_left > 0
                       OR b.cost_left > 0
                ) AS batches_count
            FROM %1$I.store_batches b
            WHERE b.store_id = $1
            GROUP BY b.material_id
        )

        SELECT
            sb.store_id,
            sb.material_id,
            mat.name::text,
            mat.category_id::bigint,
            cat.name::text,
            mat.is_instrument,
            COALESCE(sb.qty, 0),
            COALESCE(sb.fact_qty, 0),
            u.name::text,
            wu.name::text,
            COALESCE(bt.uses_left, 0),
            COALESCE(bt.cost_left, 0),
            COALESCE(bt.batches_count, 0)

        FROM %1$I.store_balances sb

        JOIN %1$I.materials mat
            ON mat.id = sb.material_id

        LEFT JOIN %1$I.material_categories cat
            ON cat.id = mat.category_id

        LEFT JOIN %1$I.units u
            ON u.id = mat.unit_id

        LEFT JOIN %1$I.units wu
            ON wu.id = mat.weightunit_id

        LEFT JOIN batch_totals bt
            ON bt.material_id = sb.material_id

        WHERE sb.store_id = $1

        ORDER BY
            cat.name,
            mat.name,
            mat.id

    $sql$, p_schema)

    USING p_store_id;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_store_balances_at_date(p_schema text, p_store_id bigint, p_as_of date)
 RETURNS TABLE(store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, is_instrument boolean, qty numeric, fact_qty numeric, unit_name text, weight_unit_name text, uses_left numeric, cost_left numeric, batches_count bigint)
 LANGUAGE plpgsql
 STABLE
AS $function$
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_schema IS NULL
            OR p_schema !~ '^clinic_[1-9][0-9]*$'
        THEN
            RAISE EXCEPTION 'Invalid clinic schema';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM pg_namespace
            WHERE nspname = p_schema
        ) THEN
            RAISE EXCEPTION 'Clinic schema does not exist';
        END IF;

        IF p_store_id IS NULL OR p_store_id <= 0 THEN
            RAISE EXCEPTION 'Invalid store ID';
        END IF;

        IF p_as_of IS NULL OR NOT isfinite(p_as_of) THEN
            RAISE EXCEPTION 'Invalid report date';
        END IF;

        --------------------------------------------------
        -- 2. Calculate historical balances
        --------------------------------------------------

        RETURN QUERY EXECUTE format($sql$

            WITH material_totals AS (
                SELECT
                    t.store_id,
                    t.material_id,

                    SUM(t.closing_qty) AS qty,
                    SUM(t.closing_fact_qty) AS fact_qty,
                    SUM(t.closing_uses) AS uses_left,
                    SUM(t.closing_cost) AS cost_left,

                    COUNT(*) FILTER (
                        WHERE t.closing_qty > 0
                           OR t.closing_fact_qty > 0
                           OR t.closing_uses > 0
                           OR t.closing_cost > 0
                    ) AS batches_count

                FROM core.get_store_turnover_core(
                    $1,
                    $2,
                    $3,
                    $3
                ) t

                GROUP BY
                    t.store_id,
                    t.material_id
            )

            SELECT
                mt.store_id,
                mt.material_id,
                mat.name::text,
                mat.category_id::bigint,
                cat.name::text,
                mat.is_instrument,

                mt.qty,
                mt.fact_qty,

                u.name::text,
                wu.name::text,

                mt.uses_left,
                mt.cost_left,
                mt.batches_count

            FROM material_totals mt

            JOIN %1$I.materials mat
                ON mat.id = mt.material_id

            LEFT JOIN %1$I.material_categories cat
                ON cat.id = mat.category_id

            LEFT JOIN %1$I.units u
                ON u.id = mat.unit_id

            LEFT JOIN %1$I.units wu
                ON wu.id = mat.weightunit_id

            ORDER BY
                cat.name NULLS LAST,
                mat.name,
                mat.id

        $sql$, p_schema)

        USING p_schema, p_store_id, p_as_of;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_balances_report(p_schema text, p_store_id bigint, p_category_id bigint DEFAULT NULL::bigint, p_search text DEFAULT NULL::text, p_is_instrument boolean DEFAULT NULL::boolean, p_hide_zero boolean DEFAULT true, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE sql
 STABLE
AS $function$

    SELECT core.get_store_balances_report(
        p_schema,
        p_store_id,
        p_category_id,
        p_search,
        p_is_instrument,
        p_hide_zero,
        p_page,
        p_per_page,
        NULL::date
    );

$function$
;
CREATE OR REPLACE FUNCTION core.get_store_balances_report(p_schema text, p_store_id bigint, p_category_id bigint, p_search text, p_is_instrument boolean, p_hide_zero boolean, p_page integer, p_per_page integer, p_as_of date)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
DECLARE
    v_result jsonb;
BEGIN

    IF p_schema IS NULL
       OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace
        WHERE nspname = p_schema
    ) THEN
        RAISE EXCEPTION 'Clinic schema does not exist';
    END IF;

    IF p_store_id IS NULL OR p_store_id <= 0 THEN
        RAISE EXCEPTION 'Invalid store ID';
    END IF;

    IF p_as_of IS NOT NULL
       AND NOT isfinite(p_as_of)
    THEN
        RAISE EXCEPTION 'Invalid report date';
    END IF;

    IF p_page IS NULL
       OR p_page < 1
       OR p_per_page IS NULL
       OR p_per_page NOT BETWEEN 1 AND 100
    THEN
        RAISE EXCEPTION 'Invalid pagination parameters';
    END IF;

    WITH source_data AS MATERIALIZED (

        SELECT b.*
        FROM core.get_store_balances(
            p_schema,
            p_store_id
        ) b
        WHERE p_as_of IS NULL

        UNION ALL

        SELECT b.*
        FROM core.get_store_balances_at_date(
            p_schema,
            p_store_id,
            p_as_of
        ) b
        WHERE p_as_of IS NOT NULL

    ),

    filtered AS MATERIALIZED (

        SELECT b.*
        FROM source_data b

        WHERE
            (
                p_category_id IS NULL
                OR b.category_id = p_category_id
            )

            AND (
                NULLIF(BTRIM(p_search), '') IS NULL
                OR STRPOS(
                    LOWER(b.material_name),
                    LOWER(BTRIM(p_search))
                ) > 0
            )

            AND (
                p_is_instrument IS NULL
                OR b.is_instrument = p_is_instrument
            )

            AND (
                NOT COALESCE(p_hide_zero, true)
                OR b.qty <> 0
                OR b.fact_qty <> 0
                OR b.uses_left <> 0
                OR b.cost_left <> 0
            )

    ),

    summary AS (

        SELECT
            COUNT(*) AS materials_count,

            COALESCE(
                SUM(cost_left), 0
            ) AS cost_total,

            COALESCE(
                SUM(batches_count), 0
            ) AS batches_count,

            COUNT(*) FILTER (
                WHERE is_instrument = true
            ) AS instruments_count,

            COUNT(*) FILTER (
                WHERE qty = 0
                  AND fact_qty = 0
                  AND uses_left = 0
                  AND cost_left = 0
            ) AS zero_balance_count

        FROM filtered

    ),

    paginated AS (

        SELECT *
        FROM filtered

        ORDER BY
            category_name NULLS LAST,
            material_name,
            material_id

        LIMIT p_per_page

        OFFSET (
            (p_page::bigint - 1) * p_per_page
        )

    )

    SELECT jsonb_build_object(

        'data',

        COALESCE(
            (
                SELECT jsonb_agg(
                    to_jsonb(p)
                    ORDER BY
                        p.category_name NULLS LAST,
                        p.material_name,
                        p.material_id
                )
                FROM paginated p
            ),
            '[]'::jsonb
        ),

        'summary',

        to_jsonb(s),

        'pagination',

        jsonb_build_object(
            'current_page', p_page,
            'per_page', p_per_page,
            'total', s.materials_count,
            'last_page', GREATEST(
                1,
                CEIL(
                    s.materials_count::numeric / p_per_page
                )::bigint
            )
        )

    )

    INTO v_result
    FROM summary s;

    RETURN v_result;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_store_batches(p_schema text, p_store_id bigint, p_as_of date DEFAULT NULL::date)
 RETURNS TABLE(batch_id bigint, store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, is_instrument boolean, arrived_at date, expiry_date date, supplier_id bigint, supplier_name text, invoice_id bigint, source_type text, source_id bigint, source_item_id bigint, parent_batch_id bigint, qty numeric, qty_left numeric, unit_name text, unit_short_name text, fact_qty numeric, fact_qty_left numeric, weight_unit_name text, weight_unit_short_name text, uses_total numeric, uses_left numeric, price_per_unit numeric, cost_total numeric, cost_left numeric)
 LANGUAGE sql
 STABLE
AS $function$

        SELECT *
        FROM core.get_store_batches(
            p_schema,
            p_store_id,
            p_as_of,
            NULL::bigint
        );

    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_batches(p_schema text, p_store_id bigint, p_as_of date, p_material_id bigint)
 RETURNS TABLE(batch_id bigint, store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, is_instrument boolean, arrived_at date, expiry_date date, supplier_id bigint, supplier_name text, invoice_id bigint, source_type text, source_id bigint, source_item_id bigint, parent_batch_id bigint, qty numeric, qty_left numeric, unit_name text, unit_short_name text, fact_qty numeric, fact_qty_left numeric, weight_unit_name text, weight_unit_short_name text, uses_total numeric, uses_left numeric, price_per_unit numeric, cost_total numeric, cost_left numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_schema IS NULL
            OR p_schema !~ '^clinic_[1-9][0-9]*$'
        THEN
            RAISE EXCEPTION 'Invalid clinic schema';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM pg_namespace n
            WHERE n.nspname = p_schema
        ) THEN
            RAISE EXCEPTION 'Clinic schema does not exist';
        END IF;

        IF p_store_id IS NULL OR p_store_id <= 0 THEN
            RAISE EXCEPTION 'Invalid store ID';
        END IF;

        IF p_as_of IS NOT NULL
            AND NOT isfinite(p_as_of)
        THEN
            RAISE EXCEPTION 'Invalid report date';
        END IF;

        IF p_material_id IS NOT NULL
            AND p_material_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid material ID';
        END IF;

        --------------------------------------------------
        -- 2. Calculate batch balances
        --------------------------------------------------

        RETURN QUERY EXECUTE format($sql$

            WITH balances AS MATERIALIZED (

                -- Current balances

                SELECT
                    b.id AS batch_id,
                    b.store_id,
                    b.material_id,
                    b.qty_left,
                    b.fact_qty_left,
                    COALESCE(b.uses_left, 0) AS uses_left,
                    b.cost_left

                FROM %1$I.store_batches b

                WHERE b.store_id = $1
                  AND $2 IS NULL
                  AND (
                      $4 IS NULL
                      OR b.material_id = $4
                  )

                UNION ALL

                -- Historical balances

                SELECT
                    t.batch_id,
                    t.store_id,
                    t.material_id,
                    t.closing_qty,
                    t.closing_fact_qty,
                    t.closing_uses,
                    t.closing_cost

                FROM core.get_store_turnover_core(
                    $3,
                    $1,
                    $2,
                    $2,
                    $4
                ) t

                WHERE $2 IS NOT NULL
            )

            --------------------------------------------------
            -- 3. Batch metadata
            --------------------------------------------------

            SELECT
                b.id,
                b.store_id,
                b.material_id,
                mat.name::text,
                mat.category_id::bigint,
                cat.name::text,
                mat.is_instrument,

                b.arrived_at,
                b.expiry_date,
                b.supplier_id,
                sup.name::text,

                b.invoice_id,
                b.source_type::text,
                b.source_id,
                b.source_item_id,
                b.parent_batch_id,

                b.qty,
                bal.qty_left,
                u.name::text,
                u.short_name::text,

                b.fact_qty,
                bal.fact_qty_left,
                wu.name::text,
                wu.short_name::text,

                COALESCE(b.uses_total, 0),
                bal.uses_left,

                b.price_per_unit,
                b.cost_total,
                bal.cost_left

            FROM balances bal

            JOIN %1$I.store_batches b
              ON b.id = bal.batch_id
             AND b.store_id = bal.store_id
             AND b.material_id = bal.material_id

            JOIN %1$I.materials mat
              ON mat.id = b.material_id

            LEFT JOIN %1$I.material_categories cat
              ON cat.id = mat.category_id

            LEFT JOIN %1$I.suppliers sup
              ON sup.id = b.supplier_id

            LEFT JOIN %1$I.units u
              ON u.id = mat.unit_id

            LEFT JOIN %1$I.units wu
              ON wu.id = mat.weightunit_id

            ORDER BY
                cat.name NULLS LAST,
                mat.name,
                b.arrived_at,
                b.id

        $sql$, p_schema)

        USING
            p_store_id,
            p_as_of,
            p_schema,
            p_material_id;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_batches_report(p_schema text, p_store_id bigint, p_as_of date DEFAULT NULL::date, p_category_id bigint DEFAULT NULL::bigint, p_search text DEFAULT NULL::text, p_is_instrument boolean DEFAULT NULL::boolean, p_supplier_id bigint DEFAULT NULL::bigint, p_expiry_status text DEFAULT NULL::text, p_hide_zero boolean DEFAULT true, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
DECLARE
    v_result jsonb;
    v_report_date date;
BEGIN
    IF p_schema IS NULL
        OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace n
        WHERE n.nspname = p_schema
    ) THEN
        RAISE EXCEPTION 'Clinic schema does not exist';
    END IF;

    IF p_store_id IS NULL OR p_store_id <= 0 THEN
        RAISE EXCEPTION 'Invalid store ID';
    END IF;

    IF p_as_of IS NOT NULL
        AND NOT isfinite(p_as_of)
    THEN
        RAISE EXCEPTION 'Invalid report date';
    END IF;

    IF p_category_id IS NOT NULL
        AND p_category_id <= 0
    THEN
        RAISE EXCEPTION 'Invalid category ID';
    END IF;

    IF p_supplier_id IS NOT NULL
        AND p_supplier_id <= 0
    THEN
        RAISE EXCEPTION 'Invalid supplier ID';
    END IF;

    IF p_expiry_status IS NOT NULL
        AND p_expiry_status NOT IN (
            'expired',
            'expiring',
            'valid',
            'no_expiry'
        )
    THEN
        RAISE EXCEPTION 'Invalid expiry status';
    END IF;

    IF p_page IS NULL
        OR p_page < 1
        OR p_per_page IS NULL
        OR p_per_page NOT BETWEEN 1 AND 100
    THEN
        RAISE EXCEPTION 'Invalid pagination parameters';
    END IF;

    v_report_date := COALESCE(
        p_as_of,
        (
            CURRENT_TIMESTAMP
            AT TIME ZONE 'Europe/Kyiv'
        )::date
    );

    WITH source_data AS MATERIALIZED (
        SELECT
            b.*,

            (
                b.qty_left > 0
                OR b.fact_qty_left > 0
                OR b.uses_left > 0
                OR b.cost_left > 0
            ) AS is_active,

            CASE
                WHEN b.expiry_date IS NULL
                    THEN 'no_expiry'

                WHEN b.expiry_date < v_report_date
                    THEN 'expired'

                WHEN b.expiry_date <= v_report_date + 30
                    THEN 'expiring'

                ELSE 'valid'
            END AS expiry_status,

            b.expiry_date - v_report_date
                AS days_until_expiry

        FROM core.get_store_batches(
            p_schema,
            p_store_id,
            p_as_of
        ) b
    ),

    filtered AS MATERIALIZED (
        SELECT b.*
        FROM source_data b
        WHERE
            (
                p_category_id IS NULL
                OR b.category_id = p_category_id
            )

            AND (
                NULLIF(BTRIM(p_search), '') IS NULL
                OR STRPOS(
                    LOWER(b.material_name),
                    LOWER(BTRIM(p_search))
                ) > 0
            )

            AND (
                p_is_instrument IS NULL
                OR b.is_instrument = p_is_instrument
            )

            AND (
                p_supplier_id IS NULL
                OR b.supplier_id = p_supplier_id
            )

            AND (
                p_expiry_status IS NULL
                OR b.expiry_status = p_expiry_status
            )

            AND (
                NOT COALESCE(p_hide_zero, true)
                OR b.qty_left <> 0
                OR b.fact_qty_left <> 0
                OR b.uses_left <> 0
                OR b.cost_left <> 0
            )
    ),

    summary AS (
        SELECT
            COUNT(*) AS batches_count,

            COUNT(DISTINCT material_id)
                AS materials_count,

            COUNT(*) FILTER (
                WHERE is_active
            ) AS active_batches_count,

            COUNT(*) FILTER (
                WHERE qty_left = 0
                  AND fact_qty_left = 0
                  AND uses_left = 0
                  AND cost_left = 0
            ) AS zero_batches_count,

            COUNT(*) FILTER (
                WHERE is_active
                  AND is_instrument
            ) AS instrument_batches_count,

            COUNT(*) FILTER (
                WHERE is_active
                  AND expiry_status = 'expired'
            ) AS expired_batches_count,

            COUNT(*) FILTER (
                WHERE is_active
                  AND expiry_status = 'expiring'
            ) AS expiring_batches_count,

            COUNT(*) FILTER (
                WHERE is_active
                  AND expiry_status = 'no_expiry'
            ) AS no_expiry_batches_count,

            COALESCE(SUM(cost_total), 0)
                AS initial_cost_total,

            COALESCE(SUM(cost_left), 0)
                AS cost_total,

            COALESCE(
                SUM(cost_left) FILTER (
                    WHERE is_active
                      AND expiry_status = 'expired'
                ),
                0
            ) AS expired_cost_total,

            COALESCE(
                SUM(cost_left) FILTER (
                    WHERE is_active
                      AND expiry_status = 'expiring'
                ),
                0
            ) AS expiring_cost_total

        FROM filtered
    ),

    paginated AS (
        SELECT *
        FROM filtered
        ORDER BY
            category_name NULLS LAST,
            material_name,
            arrived_at,
            batch_id

        LIMIT p_per_page
        OFFSET (
            (p_page::bigint - 1) * p_per_page
        )
    )

    SELECT jsonb_build_object(
        'data',
        COALESCE(
            (
                SELECT jsonb_agg(
                    to_jsonb(p)
                    ORDER BY
                        p.category_name NULLS LAST,
                        p.material_name,
                        p.arrived_at,
                        p.batch_id
                )
                FROM paginated p
            ),
            '[]'::jsonb
        ),

        'summary',
        to_jsonb(s),

        'report_date',
        v_report_date,

        'pagination',
        jsonb_build_object(
            'current_page', p_page,
            'per_page', p_per_page,
            'total', s.batches_count,
            'last_page',
            GREATEST(
                1,
                CEIL(
                    s.batches_count::numeric / p_per_page
                )::bigint
            )
        )
    )
    INTO v_result
    FROM summary s;

    RETURN v_result;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_store_instrument_resource_details(p_schema text, p_store_id bigint, p_as_of date DEFAULT NULL::date)
 RETURNS TABLE(store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, batch_id bigint, arrived_at date, qty numeric, qty_left numeric, uses_total numeric, uses_consumed numeric, uses_written_off numeric, uses_left numeric, resource_left_percent numeric, cost_total numeric, consumed_cost numeric, written_off_cost numeric, cost_left numeric)
 LANGUAGE sql
 STABLE
AS $function$

        SELECT *
        FROM core.get_store_instrument_resource_details(
            p_schema,
            p_store_id,
            p_as_of,
            NULL::bigint
        );

    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_instrument_resource_details(p_schema text, p_store_id bigint, p_as_of date, p_material_id bigint)
 RETURNS TABLE(store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, batch_id bigint, arrived_at date, qty numeric, qty_left numeric, uses_total numeric, uses_consumed numeric, uses_written_off numeric, uses_left numeric, resource_left_percent numeric, cost_total numeric, consumed_cost numeric, written_off_cost numeric, cost_left numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_schema IS NULL
            OR p_schema !~ '^clinic_[1-9][0-9]*$'
        THEN
            RAISE EXCEPTION 'Invalid clinic schema'
                USING ERRCODE = '22023';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM pg_namespace
            WHERE nspname = p_schema
        ) THEN
            RAISE EXCEPTION 'Clinic schema does not exist'
                USING ERRCODE = '22023';
        END IF;

        IF p_store_id IS NULL OR p_store_id <= 0 THEN
            RAISE EXCEPTION 'Invalid store id'
                USING ERRCODE = '22023';
        END IF;

        IF p_as_of IS NOT NULL
            AND NOT isfinite(p_as_of)
        THEN
            RAISE EXCEPTION 'Invalid report date'
                USING ERRCODE = '22023';
        END IF;

        IF p_material_id IS NOT NULL
            AND p_material_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid material id'
                USING ERRCODE = '22023';
        END IF;

        --------------------------------------------------
        -- 2. Instrument resource and cost
        --------------------------------------------------

        RETURN QUERY EXECUTE format($sql$

            WITH batches AS MATERIALIZED (

                SELECT b.*

                FROM core.get_store_batches(
                    $1,
                    $2,
                    $3,
                    $4
                ) b

                WHERE b.is_instrument = true
            ),

            operations AS (

                SELECT
                    sm.batch_id,

                    COALESCE(
                        SUM(sm.uses_qty)
                        FILTER (
                            WHERE f.operation = 'consume'
                        ),
                        0
                    ) AS uses_consumed,

                    COALESCE(
                        SUM(sm.uses_qty)
                        FILTER (
                            WHERE f.operation = 'write_off'
                        ),
                        0
                    ) AS uses_written_off,

                    COALESCE(
                        SUM(sm.cost_amount)
                        FILTER (
                            WHERE f.operation = 'consume'
                        ),
                        0
                    ) AS consumed_cost,

                    COALESCE(
                        SUM(sm.cost_amount)
                        FILTER (
                            WHERE f.operation = 'write_off'
                        ),
                        0
                    ) AS written_off_cost

                FROM %1$I.store_movements sm

                JOIN batches b
                  ON b.batch_id = sm.batch_id
                 AND b.store_id = sm.store_id
                 AND b.material_id = sm.material_id

                JOIN %1$I.act_material_financials f
                  ON f.movement_id = sm.id

                WHERE sm.store_id = $2
                  AND sm.direction = -1
                  AND sm.document_type = 'act'
                  AND (
                      $3 IS NULL
                      OR sm.created_at < $3 + INTERVAL '1 day'
                  )
                  AND (
                      $4 IS NULL
                      OR sm.material_id = $4
                  )

                GROUP BY sm.batch_id
            )

            SELECT
                b.store_id,
                b.material_id,
                b.material_name,
                b.category_id,
                b.category_name,
                b.batch_id,
                b.arrived_at,

                b.qty,
                b.qty_left,

                b.uses_total,
                COALESCE(o.uses_consumed, 0),
                COALESCE(o.uses_written_off, 0),
                b.uses_left,

                ROUND(
                    b.uses_left * 100.0
                    / NULLIF(b.uses_total, 0),
                    2
                ),

                b.cost_total,
                COALESCE(o.consumed_cost, 0),
                COALESCE(o.written_off_cost, 0),
                b.cost_left

            FROM batches b

            LEFT JOIN operations o
              ON o.batch_id = b.batch_id

            ORDER BY
                b.category_name NULLS LAST,
                b.material_name,
                b.material_id,
                b.batch_id

        $sql$, p_schema)

        USING
            p_schema,
            p_store_id,
            p_as_of,
            p_material_id;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_instrument_resource_details_report(p_schema text, p_store_id bigint, p_material_id bigint, p_as_of date DEFAULT NULL::date, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
    DECLARE
        v_result jsonb;
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_material_id IS NULL
            OR p_material_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid material id'
                USING ERRCODE = '22023';
        END IF;

        IF p_page IS NULL OR p_page < 1 THEN
            RAISE EXCEPTION 'Invalid page'
                USING ERRCODE = '22023';
        END IF;

        IF p_per_page IS NULL
            OR p_per_page < 1
            OR p_per_page > 100
        THEN
            RAISE EXCEPTION 'Invalid per page'
                USING ERRCODE = '22023';
        END IF;

        --------------------------------------------------
        -- 2. Get and classify instrument batches
        --------------------------------------------------

        WITH classified AS MATERIALIZED (

            SELECT
                r.*,

                core.get_instrument_resource_status(
                    r.qty_left,
                    r.uses_total,
                    r.uses_left
                ) AS resource_status

            FROM core.get_store_instrument_resource_details(
                p_schema,
                p_store_id,
                p_as_of,
                p_material_id
            ) r
        ),

        source_data AS MATERIALIZED (

            SELECT
                c.*,

                (
                    c.resource_status IN (
                        'new',
                        'working',
                        'low_resource'
                    )
                ) AS is_active

            FROM classified c
        ),

        --------------------------------------------------
        -- 3. Summary before pagination
        --------------------------------------------------

        summary AS (

            SELECT
                COUNT(*) AS batches_count,

                COUNT(*) FILTER (
                    WHERE is_active
                ) AS active_batches_count,

                COUNT(*) FILTER (
                    WHERE resource_status = 'new'
                ) AS new_batches_count,

                COUNT(*) FILTER (
                    WHERE resource_status = 'working'
                ) AS working_batches_count,

                COUNT(*) FILTER (
                    WHERE resource_status = 'low_resource'
                ) AS low_resource_batches_count,

                COUNT(*) FILTER (
                    WHERE resource_status = 'depleted'
                ) AS depleted_batches_count,

                COUNT(*) FILTER (
                    WHERE resource_status = 'unknown'
                ) AS unknown_batches_count,

                COALESCE(SUM(qty), 0) AS qty,
                COALESCE(SUM(qty_left), 0) AS qty_left,

                COALESCE(SUM(uses_total), 0) AS uses_total,
                COALESCE(SUM(uses_consumed), 0) AS uses_consumed,
                COALESCE(SUM(uses_written_off), 0) AS uses_written_off,
                COALESCE(SUM(uses_left), 0) AS uses_left,

                COALESCE(SUM(cost_total), 0) AS cost_total,
                COALESCE(SUM(consumed_cost), 0) AS consumed_cost,
                COALESCE(SUM(written_off_cost), 0) AS written_off_cost,
                COALESCE(SUM(cost_left), 0) AS cost_left

            FROM source_data
        ),

        --------------------------------------------------
        -- 4. Pagination
        --------------------------------------------------

        paginated AS (

            SELECT *
            FROM source_data

            ORDER BY
                arrived_at,
                batch_id

            LIMIT p_per_page

            OFFSET (
                (p_page::bigint - 1) * p_per_page
            )
        )

        --------------------------------------------------
        -- 5. Build JSON response
        --------------------------------------------------

        SELECT jsonb_build_object(

            'data',
            COALESCE(
                (
                    SELECT jsonb_agg(
                        to_jsonb(p)
                        ORDER BY
                            p.arrived_at,
                            p.batch_id
                    )
                    FROM paginated p
                ),
                '[]'::jsonb
            ),

            'summary',
            to_jsonb(s),

            'store_id',
            p_store_id,

            'material_id',
            p_material_id,

            'report_date',
            COALESCE(
                p_as_of,
                (CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Kyiv')::date
            ),

            'pagination',
            jsonb_build_object(
                'current_page', p_page,
                'per_page', p_per_page,
                'total', s.batches_count,
                'last_page',
                GREATEST(
                    1,
                    CEIL(
                        s.batches_count::numeric / p_per_page
                    )::bigint
                )
            )

        )
        INTO v_result
        FROM summary s;

        RETURN v_result;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_instrument_resources(p_schema text, p_store_id bigint, p_as_of date DEFAULT NULL::date)
 RETURNS TABLE(store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, qty numeric, qty_left numeric, batches_count bigint, active_batches_count bigint, new_batches_count bigint, working_batches_count bigint, low_resource_batches_count bigint, depleted_batches_count bigint, unknown_batches_count bigint, uses_total numeric, uses_consumed numeric, uses_written_off numeric, uses_left numeric, resource_left_percent numeric, active_resource_left_percent numeric, min_active_resource_percent numeric, cost_total numeric, consumed_cost numeric, written_off_cost numeric, cost_left numeric)
 LANGUAGE sql
 STABLE
AS $function$

        WITH classified AS MATERIALIZED (

            SELECT
                r.*,

                core.get_instrument_resource_status(
                    r.qty_left,
                    r.uses_total,
                    r.uses_left
                ) AS resource_status

            FROM core.get_store_instrument_resource_details(
                p_schema,
                p_store_id,
                p_as_of
            ) r
        ),

        source_data AS (

            SELECT
                c.*,

                (
                    c.resource_status IN (
                        'new',
                        'working',
                        'low_resource'
                    )
                ) AS is_active

            FROM classified c
        )

        SELECT
            r.store_id,
            r.material_id,
            r.material_name,
            r.category_id,
            r.category_name,

            SUM(r.qty),
            SUM(r.qty_left),

            COUNT(*) AS batches_count,

            COUNT(*) FILTER (
                WHERE r.is_active
            ) AS active_batches_count,

            COUNT(*) FILTER (
                WHERE r.resource_status = 'new'
            ) AS new_batches_count,

            COUNT(*) FILTER (
                WHERE r.resource_status = 'working'
            ) AS working_batches_count,

            COUNT(*) FILTER (
                WHERE r.resource_status = 'low_resource'
            ) AS low_resource_batches_count,

            COUNT(*) FILTER (
                WHERE r.resource_status = 'depleted'
            ) AS depleted_batches_count,

            COUNT(*) FILTER (
                WHERE r.resource_status = 'unknown'
            ) AS unknown_batches_count,

            SUM(r.uses_total),
            SUM(r.uses_consumed),
            SUM(r.uses_written_off),
            SUM(r.uses_left),

            ROUND(
                SUM(r.uses_left) * 100.0
                / NULLIF(SUM(r.uses_total), 0),
                2
            ) AS resource_left_percent,

            ROUND(
                SUM(r.uses_left) FILTER (
                    WHERE r.is_active
                ) * 100.0
                / NULLIF(
                    SUM(r.uses_total) FILTER (
                        WHERE r.is_active
                    ),
                    0
                ),
                2
            ) AS active_resource_left_percent,

            MIN(r.resource_left_percent) FILTER (
                WHERE r.is_active
            ) AS min_active_resource_percent,

            SUM(r.cost_total),
            SUM(r.consumed_cost),
            SUM(r.written_off_cost),
            SUM(r.cost_left)

        FROM source_data r

        GROUP BY
            r.store_id,
            r.material_id,
            r.material_name,
            r.category_id,
            r.category_name

        ORDER BY
            r.category_name NULLS LAST,
            r.material_name,
            r.material_id;

    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_instrument_resources_report(p_schema text, p_store_id bigint, p_as_of date DEFAULT NULL::date, p_category_id bigint DEFAULT NULL::bigint, p_search text DEFAULT NULL::text, p_resource_status text DEFAULT NULL::text, p_hide_zero boolean DEFAULT true, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
    DECLARE
        v_result jsonb;
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_category_id IS NOT NULL
            AND p_category_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid category id'
                USING ERRCODE = '22023';
        END IF;

        IF p_resource_status IS NOT NULL
            AND p_resource_status NOT IN (
                'new',
                'working',
                'low_resource',
                'depleted',
                'unknown'
            )
        THEN
            RAISE EXCEPTION 'Invalid resource status'
                USING ERRCODE = '22023';
        END IF;

        IF p_page IS NULL OR p_page < 1 THEN
            RAISE EXCEPTION 'Invalid page'
                USING ERRCODE = '22023';
        END IF;

        IF p_per_page IS NULL
            OR p_per_page < 1
            OR p_per_page > 100
        THEN
            RAISE EXCEPTION 'Invalid per page'
                USING ERRCODE = '22023';
        END IF;

        --------------------------------------------------
        -- 2. Get aggregated instrument resources
        --------------------------------------------------

        WITH source_data AS MATERIALIZED (

            SELECT r.*

            FROM core.get_store_instrument_resources(
                p_schema,
                p_store_id,
                p_as_of
            ) r
        ),

        --------------------------------------------------
        -- 3. Apply filters
        --------------------------------------------------

        filtered AS MATERIALIZED (

            SELECT r.*

            FROM source_data r

            WHERE (
                p_category_id IS NULL
                OR r.category_id = p_category_id
            )

            AND (
                NULLIF(BTRIM(p_search), '') IS NULL
                OR STRPOS(
                    LOWER(r.material_name),
                    LOWER(BTRIM(p_search))
                ) > 0
            )

            AND (
                NOT COALESCE(p_hide_zero, true)
                OR r.qty_left <> 0
                OR r.uses_left <> 0
                OR r.cost_left <> 0
                OR r.unknown_batches_count > 0
            )

            AND (
                p_resource_status IS NULL

                OR (
                    p_resource_status = 'new'
                    AND r.new_batches_count > 0
                )

                OR (
                    p_resource_status = 'working'
                    AND r.working_batches_count > 0
                )

                OR (
                    p_resource_status = 'low_resource'
                    AND r.low_resource_batches_count > 0
                )

                OR (
                    p_resource_status = 'depleted'
                    AND r.depleted_batches_count > 0
                )

                OR (
                    p_resource_status = 'unknown'
                    AND r.unknown_batches_count > 0
                )
            )
        ),

        --------------------------------------------------
        -- 4. Summary before pagination
        --------------------------------------------------

        summary AS (

            SELECT
                COUNT(*) AS materials_count,

                COALESCE(
                    SUM(batches_count), 0
                ) AS batches_count,

                COALESCE(
                    SUM(active_batches_count), 0
                ) AS active_batches_count,

                COALESCE(
                    SUM(new_batches_count), 0
                ) AS new_batches_count,

                COALESCE(
                    SUM(working_batches_count), 0
                ) AS working_batches_count,

                COALESCE(
                    SUM(low_resource_batches_count), 0
                ) AS low_resource_batches_count,

                COALESCE(
                    SUM(depleted_batches_count), 0
                ) AS depleted_batches_count,

                COALESCE(
                    SUM(unknown_batches_count), 0
                ) AS unknown_batches_count,

                COALESCE(
                    SUM(qty_left), 0
                ) AS qty_left,

                COALESCE(
                    SUM(uses_total), 0
                ) AS uses_total,

                COALESCE(
                    SUM(uses_consumed), 0
                ) AS uses_consumed,

                COALESCE(
                    SUM(uses_written_off), 0
                ) AS uses_written_off,

                COALESCE(
                    SUM(uses_left), 0
                ) AS uses_left,

                COALESCE(
                    SUM(cost_total), 0
                ) AS cost_total,

                COALESCE(
                    SUM(consumed_cost), 0
                ) AS consumed_cost,

                COALESCE(
                    SUM(written_off_cost), 0
                ) AS written_off_cost,

                COALESCE(
                    SUM(cost_left), 0
                ) AS cost_left

            FROM filtered
        ),

        --------------------------------------------------
        -- 5. Pagination
        --------------------------------------------------

        paginated AS (

            SELECT *
            FROM filtered

            ORDER BY
                category_name NULLS LAST,
                material_name,
                material_id

            LIMIT p_per_page

            OFFSET (
                (p_page::bigint - 1) * p_per_page
            )
        )

        --------------------------------------------------
        -- 6. Build JSON response
        --------------------------------------------------

        SELECT jsonb_build_object(

            'data',
            COALESCE(
                (
                    SELECT jsonb_agg(
                        to_jsonb(p)
                        ORDER BY
                            p.category_name NULLS LAST,
                            p.material_name,
                            p.material_id
                    )
                    FROM paginated p
                ),
                '[]'::jsonb
            ),

            'summary',
            to_jsonb(s),

            'report_date',
            COALESCE(
                p_as_of,
                (CURRENT_TIMESTAMP AT TIME ZONE 'Europe/Kyiv')::date
            ),

            'pagination',
            jsonb_build_object(
                'current_page', p_page,
                'per_page', p_per_page,
                'total', s.materials_count,
                'last_page',
                GREATEST(
                    1,
                    CEIL(
                        s.materials_count::numeric / p_per_page
                    )::bigint
                )
            )

        )
        INTO v_result
        FROM summary s;

        RETURN v_result;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_losses_core(p_schema text, p_store_id bigint, p_date_from date, p_date_to date, p_material_id bigint DEFAULT NULL::bigint)
 RETURNS TABLE(movement_id bigint, store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, batch_id bigint, is_instrument boolean, loss_type text, qty numeric, fact_qty numeric, uses_qty numeric, unit_name text, unit_short_name text, weight_unit_name text, weight_unit_short_name text, cost_amount numeric, document_type text, document_id bigint, act_item_id bigint, created_at timestamp without time zone)
 LANGUAGE plpgsql
 STABLE
AS $function$
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_schema IS NULL
            OR p_schema !~ '^clinic_[1-9][0-9]*$'
        THEN
            RAISE EXCEPTION 'Invalid clinic schema'
                USING ERRCODE = '22023';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM pg_namespace n
            WHERE n.nspname = p_schema
        ) THEN
            RAISE EXCEPTION 'Clinic schema does not exist'
                USING ERRCODE = '22023';
        END IF;

        IF p_store_id IS NULL OR p_store_id <= 0 THEN
            RAISE EXCEPTION 'Invalid store ID'
                USING ERRCODE = '22023';
        END IF;

        IF p_date_from IS NULL
            OR p_date_to IS NULL
            OR NOT isfinite(p_date_from)
            OR NOT isfinite(p_date_to)
            OR p_date_from > p_date_to
        THEN
            RAISE EXCEPTION 'Invalid report period'
                USING ERRCODE = '22023';
        END IF;

        IF p_material_id IS NOT NULL
            AND p_material_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid material ID'
                USING ERRCODE = '22023';
        END IF;

        --------------------------------------------------
        -- 2. Loss operations
        --------------------------------------------------

        RETURN QUERY EXECUTE format($sql$

            SELECT
                sm.id AS movement_id,
                sm.store_id,
                sm.material_id,
                mat.name::text AS material_name,
                mat.category_id::bigint,
                cat.name::text AS category_name,
                sm.batch_id,
                f.is_instrument,

                'instrument_breakage'::text AS loss_type,

                sm.qty,
                sm.fact_qty,
                sm.uses_qty,

                u.name::text AS unit_name,
                u.short_name::text AS unit_short_name,
                wu.name::text AS weight_unit_name,
                wu.short_name::text AS weight_unit_short_name,

                sm.cost_amount,

                sm.document_type::text,
                sm.document_id,
                sm.act_item_id,
                sm.created_at

            FROM %1$I.store_movements sm

            JOIN %1$I.act_material_financials f
              ON f.movement_id = sm.id
             AND f.material_id = sm.material_id
             AND f.batch_id = sm.batch_id

            JOIN %1$I.materials mat
              ON mat.id = sm.material_id

            LEFT JOIN %1$I.material_categories cat
              ON cat.id = mat.category_id

            LEFT JOIN %1$I.units u
              ON u.id = mat.unit_id

            LEFT JOIN %1$I.units wu
              ON wu.id = mat.weightunit_id

            WHERE sm.store_id = $1

              AND sm.direction = -1
              AND sm.document_type = 'act'

              AND f.operation = 'write_off'
              AND f.is_instrument = TRUE

              AND sm.created_at >= $2::timestamp
              AND sm.created_at < (
                  $3::timestamp + INTERVAL '1 day'
              )

              AND (
                  $4 IS NULL
                  OR sm.material_id = $4
              )

            ORDER BY
                sm.created_at DESC,
                sm.id DESC

        $sql$, p_schema)

        USING
            p_store_id,
            p_date_from,
            p_date_to,
            p_material_id;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_losses_details_report(p_schema text, p_store_id bigint, p_material_id bigint, p_date_from date, p_date_to date, p_loss_type text DEFAULT NULL::text, p_is_instrument boolean DEFAULT NULL::boolean, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
    DECLARE
        v_result jsonb;
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_material_id IS NULL
            OR p_material_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid material ID'
                USING ERRCODE = '22023';
        END IF;

        IF p_loss_type IS NOT NULL
            AND p_loss_type NOT IN (
                'instrument_breakage',
                'expired',
                'damaged',
                'lost',
                'inventory_shortage',
                'other'
            )
        THEN
            RAISE EXCEPTION 'Invalid loss type'
                USING ERRCODE = '22023';
        END IF;

        IF p_page IS NULL OR p_page < 1 THEN
            RAISE EXCEPTION 'Invalid page'
                USING ERRCODE = '22023';
        END IF;

        IF p_per_page IS NULL
            OR p_per_page < 1
            OR p_per_page > 100
        THEN
            RAISE EXCEPTION 'Invalid per page'
                USING ERRCODE = '22023';
        END IF;

        --------------------------------------------------
        -- 2. Material loss operations
        --------------------------------------------------

        WITH source_data AS MATERIALIZED (

            SELECT l.*

            FROM core.get_store_losses_core(
                p_schema,
                p_store_id,
                p_date_from,
                p_date_to,
                p_material_id
            ) l

            WHERE (
                p_loss_type IS NULL
                OR l.loss_type = p_loss_type
            )

            AND (
                p_is_instrument IS NULL
                OR l.is_instrument = p_is_instrument
            )

        ),

        --------------------------------------------------
        -- 3. Summary before pagination
        --------------------------------------------------

        summary AS (

            SELECT
                COUNT(*) AS operations_count,

                COUNT(
                    DISTINCT (l.document_type, l.document_id)
                ) FILTER (
                    WHERE l.document_type IS NOT NULL
                      AND l.document_id IS NOT NULL
                ) AS documents_count,

                COUNT(DISTINCT l.batch_id) AS batches_count,

                COALESCE(SUM(l.qty), 0) AS qty,

                COALESCE(SUM(l.fact_qty), 0) AS fact_qty,

                COALESCE(SUM(l.uses_qty), 0) AS uses_qty,

                COALESCE(
                    SUM(l.cost_amount), 0
                ) AS loss_amount,

                MIN(l.created_at) AS first_loss_at,

                MAX(l.created_at) AS last_loss_at

            FROM source_data l

        ),

        --------------------------------------------------
        -- 4. Pagination
        --------------------------------------------------

        paginated AS (

            SELECT l.*

            FROM source_data l

            ORDER BY
                l.created_at DESC,
                l.movement_id DESC

            LIMIT p_per_page

            OFFSET (
                (p_page::bigint - 1) * p_per_page
            )

        )

        --------------------------------------------------
        -- 5. Build JSON response
        --------------------------------------------------

        SELECT jsonb_build_object(

            'data',

            COALESCE(
                (
                    SELECT jsonb_agg(
                        to_jsonb(p)
                        ORDER BY
                            p.created_at DESC,
                            p.movement_id DESC
                    )
                    FROM paginated p
                ),
                '[]'::jsonb
            ),

            'summary', to_jsonb(s),

            'store_id', p_store_id,
            'material_id', p_material_id,

            'date_from', p_date_from,
            'date_to', p_date_to,

            'pagination',

            jsonb_build_object(
                'current_page', p_page,
                'per_page', p_per_page,
                'total', s.operations_count,
                'last_page',

                GREATEST(
                    1,
                    CEIL(
                        s.operations_count::numeric
                        / p_per_page
                    )::bigint
                )
            )

        )

        INTO v_result
        FROM summary s;

        RETURN v_result;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_losses_report(p_schema text, p_store_id bigint, p_date_from date, p_date_to date, p_category_id bigint DEFAULT NULL::bigint, p_search text DEFAULT NULL::text, p_loss_type text DEFAULT NULL::text, p_is_instrument boolean DEFAULT NULL::boolean, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
    DECLARE
        v_result jsonb;
    BEGIN

        --------------------------------------------------
        -- 1. Validate filters
        --------------------------------------------------

        IF p_category_id IS NOT NULL
            AND p_category_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid category ID'
                USING ERRCODE = '22023';
        END IF;

        IF p_loss_type IS NOT NULL
            AND p_loss_type NOT IN (
                'instrument_breakage',
                'expired',
                'damaged',
                'lost',
                'inventory_shortage',
                'other'
            )
        THEN
            RAISE EXCEPTION 'Invalid loss type'
                USING ERRCODE = '22023';
        END IF;

        IF p_page IS NULL OR p_page < 1 THEN
            RAISE EXCEPTION 'Invalid page'
                USING ERRCODE = '22023';
        END IF;

        IF p_per_page IS NULL
            OR p_per_page < 1
            OR p_per_page > 100
        THEN
            RAISE EXCEPTION 'Invalid per page'
                USING ERRCODE = '22023';
        END IF;

        --------------------------------------------------
        -- 2. Filter loss operations
        --------------------------------------------------

        WITH source_data AS MATERIALIZED (

            SELECT l.*
            FROM core.get_store_losses_core(
                p_schema,
                p_store_id,
                p_date_from,
                p_date_to,
                NULL::bigint
            ) l

            WHERE (
                p_category_id IS NULL
                OR l.category_id = p_category_id
            )

            AND (
                NULLIF(BTRIM(p_search), '') IS NULL
                OR STRPOS(
                    LOWER(l.material_name),
                    LOWER(BTRIM(p_search))
                ) > 0
            )

            AND (
                p_loss_type IS NULL
                OR l.loss_type = p_loss_type
            )

            AND (
                p_is_instrument IS NULL
                OR l.is_instrument = p_is_instrument
            )

        ),

        --------------------------------------------------
        -- 3. Aggregate by material
        --------------------------------------------------

        grouped AS MATERIALIZED (

            SELECT
                l.store_id,
                l.material_id,
                l.material_name,
                l.category_id,
                l.category_name,
                l.is_instrument,

                l.unit_name,
                l.unit_short_name,
                l.weight_unit_name,
                l.weight_unit_short_name,

                COUNT(*) AS operations_count,

                COUNT(
                    DISTINCT (l.document_type, l.document_id)
                ) FILTER (
                    WHERE l.document_type IS NOT NULL
                      AND l.document_id IS NOT NULL
                ) AS documents_count,

                COUNT(DISTINCT l.batch_id) AS batches_count,

                COALESCE(SUM(l.qty), 0) AS qty,
                COALESCE(SUM(l.fact_qty), 0) AS fact_qty,
                COALESCE(SUM(l.uses_qty), 0) AS uses_qty,

                COALESCE(
                    SUM(l.cost_amount), 0
                ) AS loss_amount,

                MIN(l.created_at) AS first_loss_at,
                MAX(l.created_at) AS last_loss_at

            FROM source_data l

            GROUP BY
                l.store_id,
                l.material_id,
                l.material_name,
                l.category_id,
                l.category_name,
                l.is_instrument,

                l.unit_name,
                l.unit_short_name,
                l.weight_unit_name,
                l.weight_unit_short_name

        ),

        --------------------------------------------------
        -- 4. Summary before pagination
        --------------------------------------------------

        summary AS (

            SELECT
                COUNT(
                    DISTINCT l.material_id
                ) AS materials_count,

                COUNT(*) AS operations_count,

                COUNT(
                    DISTINCT (l.document_type, l.document_id)
                ) FILTER (
                    WHERE l.document_type IS NOT NULL
                      AND l.document_id IS NOT NULL
                ) AS documents_count,

                COUNT(DISTINCT l.batch_id) AS batches_count,

                COALESCE(
                    SUM(l.fact_qty) FILTER (
                        WHERE l.is_instrument
                    ),
                    0
                ) AS instruments_qty,

                COALESCE(
                    SUM(l.uses_qty) FILTER (
                        WHERE l.is_instrument
                    ),
                    0
                ) AS uses_qty,

                COALESCE(
                    SUM(l.cost_amount), 0
                ) AS loss_amount,

                COALESCE(
                    SUM(l.cost_amount) FILTER (
                        WHERE l.is_instrument
                    ),
                    0
                ) AS instrument_loss_amount,

                COALESCE(
                    SUM(l.cost_amount) FILTER (
                        WHERE NOT l.is_instrument
                    ),
                    0
                ) AS material_loss_amount

            FROM source_data l

        ),

        --------------------------------------------------
        -- 5. Pagination
        --------------------------------------------------

        totals AS (

            SELECT COUNT(*) AS total
            FROM grouped

        ),

        paginated AS (

            SELECT g.*
            FROM grouped g

            ORDER BY
                g.loss_amount DESC,
                g.material_name,
                g.material_id,
                g.is_instrument

            LIMIT p_per_page

            OFFSET (
                (p_page::bigint - 1) * p_per_page
            )

        )

        --------------------------------------------------
        -- 6. Build JSON response
        --------------------------------------------------

        SELECT jsonb_build_object(

            'data',

            COALESCE(
                (
                    SELECT jsonb_agg(
                        to_jsonb(p)
                        ORDER BY
                            p.loss_amount DESC,
                            p.material_name,
                            p.material_id,
                            p.is_instrument
                    )
                    FROM paginated p
                ),
                '[]'::jsonb
            ),

            'summary',

            (
                SELECT to_jsonb(s)
                FROM summary s
            ),

            'date_from', p_date_from,
            'date_to', p_date_to,

            'pagination',

            jsonb_build_object(
                'current_page', p_page,
                'per_page', p_per_page,
                'total', t.total,
                'last_page',

                GREATEST(
                    1,
                    CEIL(
                        t.total::numeric / p_per_page
                    )::bigint
                )
            )

        )

        INTO v_result
        FROM totals t;

        RETURN v_result;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_turnover(p_schema text, p_store_id bigint, p_date_from date, p_date_to date)
 RETURNS TABLE(store_id bigint, material_id bigint, material_name text, category_id bigint, category_name text, is_instrument boolean, unit_name text, unit_short_name text, weight_unit_name text, weight_unit_short_name text, opening_qty numeric, income_qty numeric, outcome_qty numeric, closing_qty numeric, opening_fact_qty numeric, income_fact_qty numeric, outcome_fact_qty numeric, closing_fact_qty numeric, opening_uses numeric, income_uses numeric, outcome_uses numeric, closing_uses numeric, opening_cost numeric, income_cost numeric, outcome_cost numeric, closing_cost numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
BEGIN

    IF p_schema IS NULL
        OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace n
        WHERE n.nspname = p_schema
    ) THEN
        RAISE EXCEPTION 'Clinic schema does not exist';
    END IF;

    IF p_store_id IS NULL OR p_store_id <= 0 THEN
        RAISE EXCEPTION 'Invalid store ID';
    END IF;

    IF p_date_from IS NULL
        OR p_date_to IS NULL
        OR NOT isfinite(p_date_from)
        OR NOT isfinite(p_date_to)
        OR p_date_from > p_date_to
    THEN
        RAISE EXCEPTION 'Invalid report period';
    END IF;

    RETURN QUERY EXECUTE format($sql$

        WITH turnover AS (
            SELECT
                t.store_id,
                t.material_id,

                SUM(t.opening_qty) AS opening_qty,
                SUM(t.income_qty) AS income_qty,
                SUM(t.outcome_qty) AS outcome_qty,
                SUM(t.closing_qty) AS closing_qty,

                SUM(t.opening_fact_qty) AS opening_fact_qty,
                SUM(t.income_fact_qty) AS income_fact_qty,
                SUM(t.outcome_fact_qty) AS outcome_fact_qty,
                SUM(t.closing_fact_qty) AS closing_fact_qty,

                SUM(t.opening_uses) AS opening_uses,
                SUM(t.income_uses) AS income_uses,
                SUM(t.outcome_uses) AS outcome_uses,
                SUM(t.closing_uses) AS closing_uses,

                SUM(t.opening_cost) AS opening_cost,
                SUM(t.income_cost) AS income_cost,
                SUM(t.outcome_cost) AS outcome_cost,
                SUM(t.closing_cost) AS closing_cost

            FROM core.get_store_turnover_core(
                $1, $2, $3, $4
            ) t

            GROUP BY
                t.store_id,
                t.material_id
        )

        SELECT
            t.store_id,
            t.material_id,
            mat.name::text,
            mat.category_id::bigint,
            cat.name::text,
            mat.is_instrument,

            u.name::text,
            u.short_name::text,
            wu.name::text,
            wu.short_name::text,

            t.opening_qty,
            t.income_qty,
            t.outcome_qty,
            t.closing_qty,

            t.opening_fact_qty,
            t.income_fact_qty,
            t.outcome_fact_qty,
            t.closing_fact_qty,

            t.opening_uses,
            t.income_uses,
            t.outcome_uses,
            t.closing_uses,

            t.opening_cost,
            t.income_cost,
            t.outcome_cost,
            t.closing_cost

        FROM turnover t

        JOIN %1$I.materials mat
            ON mat.id = t.material_id

        LEFT JOIN %1$I.material_categories cat
            ON cat.id = mat.category_id

        LEFT JOIN %1$I.units u
            ON u.id = mat.unit_id

        LEFT JOIN %1$I.units wu
            ON wu.id = mat.weightunit_id

        ORDER BY
            cat.name NULLS LAST,
            mat.name,
            t.material_id

    $sql$, p_schema)

    USING
        p_schema,
        p_store_id,
        p_date_from,
        p_date_to;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_store_turnover_core(p_schema text, p_store_id bigint, p_date_from date, p_date_to date)
 RETURNS TABLE(store_id bigint, material_id bigint, batch_id bigint, opening_qty numeric, income_qty numeric, outcome_qty numeric, closing_qty numeric, opening_fact_qty numeric, income_fact_qty numeric, outcome_fact_qty numeric, closing_fact_qty numeric, opening_uses numeric, income_uses numeric, outcome_uses numeric, closing_uses numeric, opening_cost numeric, income_cost numeric, outcome_cost numeric, closing_cost numeric)
 LANGUAGE sql
 STABLE
AS $function$

        SELECT *
        FROM core.get_store_turnover_core(
            p_schema,
            p_store_id,
            p_date_from,
            p_date_to,
            NULL::bigint
        );

    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_turnover_core(p_schema text, p_store_id bigint, p_date_from date, p_date_to date, p_material_id bigint)
 RETURNS TABLE(store_id bigint, material_id bigint, batch_id bigint, opening_qty numeric, income_qty numeric, outcome_qty numeric, closing_qty numeric, opening_fact_qty numeric, income_fact_qty numeric, outcome_fact_qty numeric, closing_fact_qty numeric, opening_uses numeric, income_uses numeric, outcome_uses numeric, closing_uses numeric, opening_cost numeric, income_cost numeric, outcome_cost numeric, closing_cost numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
    BEGIN

        --------------------------------------------------
        -- 1. Validate parameters
        --------------------------------------------------

        IF p_schema IS NULL
            OR p_schema !~ '^clinic_[1-9][0-9]*$'
        THEN
            RAISE EXCEPTION 'Invalid clinic schema';
        END IF;

        IF NOT EXISTS (
            SELECT 1
            FROM pg_namespace
            WHERE nspname = p_schema
        ) THEN
            RAISE EXCEPTION 'Clinic schema does not exist';
        END IF;

        IF p_store_id IS NULL OR p_store_id <= 0 THEN
            RAISE EXCEPTION 'Invalid store ID';
        END IF;

        IF p_date_from IS NULL
            OR p_date_to IS NULL
            OR NOT isfinite(p_date_from)
            OR NOT isfinite(p_date_to)
            OR p_date_from > p_date_to
        THEN
            RAISE EXCEPTION 'Invalid report period';
        END IF;

        IF p_material_id IS NOT NULL
            AND p_material_id <= 0
        THEN
            RAISE EXCEPTION 'Invalid material ID';
        END IF;

        --------------------------------------------------
        -- 2. Calculate stock turnover
        --------------------------------------------------

        RETURN QUERY EXECUTE format($sql$

            WITH movements AS (
                SELECT
                    m.*,
                    m.created_at < $2 AS is_opening
                FROM %I.store_movements m
                WHERE m.store_id = $1
                  AND m.created_at < $3 + INTERVAL '1 day'
                  AND (
                      $4 IS NULL
                      OR m.material_id = $4
                  )
            )

            SELECT
                m.store_id,
                m.material_id,
                m.batch_id,

                -- Quantity

                COALESCE(SUM(m.direction * m.qty)
                    FILTER (WHERE m.is_opening), 0),

                COALESCE(SUM(m.qty)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = 1), 0),

                COALESCE(SUM(m.qty)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = -1), 0),

                SUM(m.direction * m.qty),

                -- Actual quantity

                COALESCE(SUM(m.direction * m.fact_qty)
                    FILTER (WHERE m.is_opening), 0),

                COALESCE(SUM(m.fact_qty)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = 1), 0),

                COALESCE(SUM(m.fact_qty)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = -1), 0),

                SUM(m.direction * m.fact_qty),

                -- Instrument resource

                COALESCE(SUM(m.direction * m.uses_qty)
                    FILTER (WHERE m.is_opening), 0),

                COALESCE(SUM(m.uses_qty)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = 1), 0),

                COALESCE(SUM(m.uses_qty)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = -1), 0),

                SUM(m.direction * m.uses_qty),

                -- Stock cost

                COALESCE(SUM(m.direction * m.cost_amount)
                    FILTER (WHERE m.is_opening), 0),

                COALESCE(SUM(m.cost_amount)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = 1), 0),

                COALESCE(SUM(m.cost_amount)
                    FILTER (WHERE NOT m.is_opening
                        AND m.direction = -1), 0),

                SUM(m.direction * m.cost_amount)

            FROM movements m

            GROUP BY
                m.store_id,
                m.material_id,
                m.batch_id

            ORDER BY
                m.material_id,
                m.batch_id

        $sql$, p_schema)

        USING
            p_store_id,
            p_date_from,
            p_date_to,
            p_material_id;

    END;
    $function$
;
CREATE OR REPLACE FUNCTION core.get_store_turnover_details(p_schema text, p_store_id bigint, p_material_id bigint, p_date_from date, p_date_to date)
 RETURNS TABLE(movement_id bigint, store_id bigint, material_id bigint, batch_id bigint, movement_date timestamp without time zone, document_type text, document_id bigint, act_item_id bigint, direction integer, qty numeric, fact_qty numeric, uses_qty numeric, price_per_unit numeric, cost_amount numeric, running_qty numeric, running_fact_qty numeric, running_uses numeric, running_cost numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
BEGIN

    IF p_schema IS NULL
        OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace n
        WHERE n.nspname = p_schema
    ) THEN
        RAISE EXCEPTION 'Clinic schema does not exist';
    END IF;

    IF p_store_id IS NULL OR p_store_id <= 0 THEN
        RAISE EXCEPTION 'Invalid store ID';
    END IF;

    IF p_material_id IS NULL OR p_material_id <= 0 THEN
        RAISE EXCEPTION 'Invalid material ID';
    END IF;

    IF p_date_from IS NULL
        OR p_date_to IS NULL
        OR NOT isfinite(p_date_from)
        OR NOT isfinite(p_date_to)
        OR p_date_from > p_date_to
    THEN
        RAISE EXCEPTION 'Invalid report period';
    END IF;

    RETURN QUERY EXECUTE format($sql$

        WITH opening AS (
            SELECT
                COALESCE(
                    SUM(m.direction * m.qty), 0
                ) AS opening_qty,

                COALESCE(
                    SUM(m.direction * m.fact_qty), 0
                ) AS opening_fact_qty,

                COALESCE(
                    SUM(m.direction * m.uses_qty), 0
                ) AS opening_uses,

                COALESCE(
                    SUM(m.direction * m.cost_amount), 0
                ) AS opening_cost

            FROM %1$I.store_movements m

            WHERE m.store_id = $1
                AND m.material_id = $2
                AND m.created_at < $3
        ),

        movements AS (
            SELECT m.*
            FROM %1$I.store_movements m
            WHERE m.store_id = $1
                AND m.material_id = $2
                AND m.created_at >= $3
                AND m.created_at < $4 + INTERVAL '1 day'
        )

        SELECT
            m.id,
            m.store_id,
            m.material_id,
            m.batch_id,
            m.created_at,
            m.document_type::text,
            m.document_id,
            m.act_item_id,
            m.direction::integer,
            m.qty,
            m.fact_qty,
            m.uses_qty,
            m.price_per_unit,
            m.cost_amount,

            o.opening_qty
                + SUM(m.direction * m.qty)
                    OVER movement_order,

            o.opening_fact_qty
                + SUM(m.direction * m.fact_qty)
                    OVER movement_order,

            o.opening_uses
                + SUM(m.direction * m.uses_qty)
                    OVER movement_order,

            o.opening_cost
                + SUM(m.direction * m.cost_amount)
                    OVER movement_order

        FROM movements m

        CROSS JOIN opening o

        WINDOW movement_order AS (
            ORDER BY m.created_at, m.id
            ROWS BETWEEN UNBOUNDED PRECEDING
                AND CURRENT ROW
        )

        ORDER BY
            m.created_at,
            m.id

    $sql$, p_schema)

    USING
        p_store_id,
        p_material_id,
        p_date_from,
        p_date_to;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_store_turnover_details_report(p_schema text, p_store_id bigint, p_material_id bigint, p_date_from date, p_date_to date, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
DECLARE
    v_result jsonb;
BEGIN

    IF p_page IS NULL
        OR p_page < 1
        OR p_per_page IS NULL
        OR p_per_page NOT BETWEEN 1 AND 100
    THEN
        RAISE EXCEPTION 'Invalid pagination parameters';
    END IF;

    WITH source_data AS MATERIALIZED (
        SELECT d.*
        FROM core.get_store_turnover_details(
            p_schema,
            p_store_id,
            p_material_id,
            p_date_from,
            p_date_to
        ) d
    ),

    summary AS (
        SELECT
            COUNT(*) AS movements_count,

            COUNT(*) FILTER (
                WHERE direction = 1
            ) AS income_movements_count,

            COUNT(*) FILTER (
                WHERE direction = -1
            ) AS outcome_movements_count,

            COALESCE(
                SUM(cost_amount) FILTER (
                    WHERE direction = 1
                ), 0
            ) AS income_cost,

            COALESCE(
                SUM(cost_amount) FILTER (
                    WHERE direction = -1
                ), 0
            ) AS outcome_cost

        FROM source_data
    ),

    paginated AS (
        SELECT *
        FROM source_data
        ORDER BY movement_date, movement_id

        LIMIT p_per_page

        OFFSET (
            (p_page::bigint - 1) * p_per_page
        )
    )

    SELECT jsonb_build_object(

        'data',
        COALESCE(
            (
                SELECT jsonb_agg(
                    to_jsonb(p)
                    ORDER BY
                        p.movement_date,
                        p.movement_id
                )
                FROM paginated p
            ),
            '[]'::jsonb
        ),

        'summary',
        to_jsonb(s),

        'store_id',
        p_store_id,

        'material_id',
        p_material_id,

        'period',
        jsonb_build_object(
            'date_from', p_date_from,
            'date_to', p_date_to
        ),

        'pagination',
        jsonb_build_object(
            'current_page', p_page,
            'per_page', p_per_page,
            'total', s.movements_count,
            'last_page',
            GREATEST(
                1,
                CEIL(
                    s.movements_count::numeric
                    / p_per_page
                )::bigint
            )
        )

    )
    INTO v_result
    FROM summary s;

    RETURN v_result;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_store_turnover_report(p_schema text, p_store_id bigint, p_date_from date, p_date_to date, p_category_id bigint DEFAULT NULL::bigint, p_search text DEFAULT NULL::text, p_is_instrument boolean DEFAULT NULL::boolean, p_hide_inactive boolean DEFAULT true, p_page integer DEFAULT 1, p_per_page integer DEFAULT 25)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
AS $function$
DECLARE
    v_result jsonb;
BEGIN

    IF p_schema IS NULL
        OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION 'Invalid clinic schema';
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace n
        WHERE n.nspname = p_schema
    ) THEN
        RAISE EXCEPTION 'Clinic schema does not exist';
    END IF;

    IF p_store_id IS NULL OR p_store_id <= 0 THEN
        RAISE EXCEPTION 'Invalid store ID';
    END IF;

    IF p_date_from IS NULL
        OR p_date_to IS NULL
        OR NOT isfinite(p_date_from)
        OR NOT isfinite(p_date_to)
        OR p_date_from > p_date_to
    THEN
        RAISE EXCEPTION 'Invalid report period';
    END IF;

    IF p_category_id IS NOT NULL
        AND p_category_id <= 0
    THEN
        RAISE EXCEPTION 'Invalid category ID';
    END IF;

    IF p_page IS NULL
        OR p_page < 1
        OR p_per_page IS NULL
        OR p_per_page NOT BETWEEN 1 AND 100
    THEN
        RAISE EXCEPTION 'Invalid pagination parameters';
    END IF;

    WITH source_data AS MATERIALIZED (
        SELECT
            t.*,

            (
                t.income_qty <> 0
                OR t.outcome_qty <> 0
                OR t.income_fact_qty <> 0
                OR t.outcome_fact_qty <> 0
                OR t.income_uses <> 0
                OR t.outcome_uses <> 0
                OR t.income_cost <> 0
                OR t.outcome_cost <> 0
            ) AS has_movements,

            (
                t.opening_qty <> 0
                OR t.opening_fact_qty <> 0
                OR t.opening_uses <> 0
                OR t.opening_cost <> 0
            ) AS has_opening_balance,

            (
                t.closing_qty <> 0
                OR t.closing_fact_qty <> 0
                OR t.closing_uses <> 0
                OR t.closing_cost <> 0
            ) AS has_closing_balance

        FROM core.get_store_turnover(
            p_schema,
            p_store_id,
            p_date_from,
            p_date_to
        ) t
    ),

    filtered AS MATERIALIZED (
        SELECT t.*
        FROM source_data t
        WHERE
            (
                p_category_id IS NULL
                OR t.category_id = p_category_id
            )

            AND (
                NULLIF(BTRIM(p_search), '') IS NULL
                OR STRPOS(
                    LOWER(t.material_name),
                    LOWER(BTRIM(p_search))
                ) > 0
            )

            AND (
                p_is_instrument IS NULL
                OR t.is_instrument = p_is_instrument
            )

            AND (
                NOT COALESCE(p_hide_inactive, true)
                OR t.has_movements
                OR t.has_opening_balance
                OR t.has_closing_balance
            )
    ),

    summary AS (
        SELECT
            COUNT(*) AS materials_count,

            COUNT(*) FILTER (
                WHERE is_instrument
            ) AS instruments_count,

            COUNT(*) FILTER (
                WHERE NOT is_instrument
            ) AS consumables_count,

            COUNT(*) FILTER (
                WHERE has_movements
            ) AS materials_with_movements_count,

            COUNT(*) FILTER (
                WHERE NOT has_movements
            ) AS materials_without_movements_count,

            COUNT(*) FILTER (
                WHERE has_opening_balance
            ) AS opening_balance_count,

            COUNT(*) FILTER (
                WHERE has_closing_balance
            ) AS closing_balance_count,

            COALESCE(
                SUM(opening_cost), 0
            ) AS opening_cost,

            COALESCE(
                SUM(income_cost), 0
            ) AS income_cost,

            COALESCE(
                SUM(outcome_cost), 0
            ) AS outcome_cost,

            COALESCE(
                SUM(closing_cost), 0
            ) AS closing_cost

        FROM filtered
    ),

    paginated AS (
        SELECT *
        FROM filtered
        ORDER BY
            category_name NULLS LAST,
            material_name,
            material_id

        LIMIT p_per_page

        OFFSET (
            (p_page::bigint - 1) * p_per_page
        )
    )

    SELECT jsonb_build_object(

        'data',
        COALESCE(
            (
                SELECT jsonb_agg(
                    to_jsonb(p)
                    ORDER BY
                        p.category_name NULLS LAST,
                        p.material_name,
                        p.material_id
                )
                FROM paginated p
            ),
            '[]'::jsonb
        ),

        'summary',
        to_jsonb(s),

        'period',
        jsonb_build_object(
            'date_from', p_date_from,
            'date_to', p_date_to
        ),

        'pagination',
        jsonb_build_object(
            'current_page', p_page,
            'per_page', p_per_page,
            'total', s.materials_count,
            'last_page',
            GREATEST(
                1,
                CEIL(
                    s.materials_count::numeric
                    / p_per_page
                )::bigint
            )
        )

    )
    INTO v_result
    FROM summary s;

    RETURN v_result;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_store_turnover_report(p_schema text, p_store_id bigint, p_start_date timestamp without time zone, p_end_date timestamp without time zone)
 RETURNS TABLE(row_type text, movement_date timestamp without time zone, document_type character varying, document_id bigint, material_id bigint, material_name character varying, supplier_id bigint, qty numeric, direction integer, price_per_unit numeric, total_amount numeric, running_balance numeric)
 LANGUAGE plpgsql
AS $function$
BEGIN
    RETURN QUERY EXECUTE format(

$SQL$

WITH movements AS (
    SELECT
        sm.id,
        sm.document_type,
        sm.document_id,
        sm.store_id,
        sm.material_id,
        m.name AS material_name,
        sb.supplier_id,
        sm.fact_qty,
        sm.direction,
        sm.price_per_unit,
        sm.created_at
    FROM %I.store_movements sm
    JOIN %I.store_batches sb ON sb.id = sm.batch_id
    JOIN %I.materials m ON m.id = sm.material_id
    WHERE sm.store_id = %s
),

opening AS (
    SELECT
        material_id,
        SUM(fact_qty * direction) AS opening_qty
    FROM movements
    WHERE created_at < '%s'
    GROUP BY material_id
),

period_movements AS (
    SELECT *
    FROM movements
    WHERE created_at BETWEEN '%s' AND '%s'
),

combined AS (
    -- строки открытия
    SELECT
        'opening'::text AS row_type,
        '%s'::timestamp AS movement_date,
        NULL::varchar AS document_type,
        NULL::bigint AS document_id,
        o.material_id,
        m.name AS material_name,
        NULL::bigint AS supplier_id,
        o.opening_qty AS qty,
        1 AS direction,
        NULL::numeric AS price_per_unit,
        NULL::numeric AS total_amount
    FROM opening o
    JOIN %I.materials m ON m.id = o.material_id

    UNION ALL

    -- движения за период
    SELECT
        'movement',
        created_at,
        document_type,
        document_id,
        material_id,
        material_name,
        supplier_id,
        fact_qty,
        direction,
        price_per_unit,
        fact_qty * price_per_unit
    FROM period_movements
)

SELECT
    c.row_type,
    c.movement_date,
    c.document_type,
    c.document_id,
    c.material_id,
    c.material_name,
    c.supplier_id,
    c.qty,
    c.direction,
    c.price_per_unit,
    c.total_amount,
    SUM(
        CASE
            WHEN c.row_type = 'opening' THEN c.qty
            ELSE c.qty * c.direction
        END
    ) OVER (
        PARTITION BY c.material_id
        ORDER BY c.movement_date
    ) AS running_balance
FROM combined c
ORDER BY c.material_id, c.movement_date;

$SQL$,

p_schema,
p_schema,
p_schema,
p_store_id,
p_start_date,
p_start_date,
p_end_date,
p_start_date,
p_schema
);

END;
$function$
;
CREATE OR REPLACE FUNCTION core.get_supplier_ledger_by_clinic(p_schema_name text, p_supplier_id bigint DEFAULT NULL::bigint, p_store_ids bigint[] DEFAULT NULL::bigint[], p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date)
 RETURNS TABLE(supplier_id bigint, supplier_name character varying, row_type text, created_at timestamp without time zone, document_type character varying, document_id bigint, debit numeric, credit numeric, net_sum numeric, tax_sum numeric, total_sum numeric, running_balance numeric)
 LANGUAGE plpgsql
AS $function$
DECLARE
    sql TEXT;
BEGIN

    sql := format($f$

WITH all_movements AS (
    SELECT
        sm.supplier_id,
        sm.created_at,
        sm.document_type,
        sm.document_id,
        sm.net_sum,
        sm.tax_sum,
        sm.total_sum,
        CASE WHEN sm.document_type = 'income' THEN sm.total_sum ELSE 0 END AS debit,
        CASE WHEN sm.document_type = 'payment' THEN sm.total_sum ELSE 0 END AS credit,
        CASE 
            WHEN sm.document_type = 'income' THEN sm.total_sum
            WHEN sm.document_type = 'payment' THEN -sm.total_sum
        END AS amount
    FROM %I.supplier_movements sm
    WHERE ($1 IS NULL OR sm.supplier_id = $1)
),

opening_balance AS (
    SELECT
        m.supplier_id,
        COALESCE(SUM(m.amount), 0) AS balance
    FROM all_movements m
    WHERE m.created_at::date < $2
    GROUP BY m.supplier_id
),

period_movements AS (
    SELECT
        m.*,
        SUM(m.amount) OVER (PARTITION BY m.supplier_id ORDER BY m.created_at, m.document_id) as period_running
    FROM all_movements m
    WHERE m.created_at::date >= $2 AND m.created_at::date <= $3
),

closing_balance AS (
    SELECT
        m.supplier_id,
        COALESCE(SUM(m.amount), 0) AS balance
    FROM all_movements m
    WHERE m.created_at::date <= $3
    GROUP BY m.supplier_id
),

suppliers_list AS (
    SELECT id as supplier_id, name as supplier_name FROM %I.suppliers s
    WHERE ($1 IS NULL OR s.id = $1)
    AND (
        EXISTS (SELECT 1 FROM opening_balance ob WHERE ob.supplier_id = s.id AND ob.balance != 0)
        OR EXISTS (SELECT 1 FROM period_movements pm WHERE pm.supplier_id = s.id)
    )
)

SELECT
    sl.supplier_id,
    sl.supplier_name::varchar,
    t.row_type,
    t.created_at,
    t.document_type::varchar,
    t.document_id,
    t.debit,
    t.credit,
    t.net_sum,
    t.tax_sum,
    t.total_sum,
    t.running_balance
FROM suppliers_list sl
CROSS JOIN LATERAL (
    -- Opening Balance Row
    SELECT
        'opening_balance'::text as row_type,
        ($2 || ' 00:00:00')::timestamp as created_at,
        NULL::varchar as document_type,
        NULL::bigint as document_id,
        0::numeric as debit,
        0::numeric as credit,
        0::numeric as net_sum,
        0::numeric as tax_sum,
        0::numeric as total_sum,
        COALESCE((SELECT ob.balance FROM opening_balance ob WHERE ob.supplier_id = sl.supplier_id), 0) as running_balance

    UNION ALL

    -- Movement Rows
    SELECT
        'movement'::text as row_type,
        pm.created_at,
        pm.document_type::varchar,
        pm.document_id,
        pm.debit,
        pm.credit,
        pm.net_sum,
        pm.tax_sum,
        pm.total_sum,
        COALESCE((SELECT ob.balance FROM opening_balance ob WHERE ob.supplier_id = sl.supplier_id), 0) + pm.period_running as running_balance
    FROM period_movements pm
    WHERE pm.supplier_id = sl.supplier_id

    UNION ALL

    -- Closing Balance Row
    SELECT
        'closing_balance'::text as row_type,
        ($3 || ' 23:59:59')::timestamp as created_at,
        NULL::varchar as document_type,
        NULL::bigint as document_id,
        0::numeric as debit,
        0::numeric as credit,
        0::numeric as net_sum,
        0::numeric as tax_sum,
        0::numeric as total_sum,
        COALESCE((SELECT cb.balance FROM closing_balance cb WHERE cb.supplier_id = sl.supplier_id), 0) as running_balance
    FROM closing_balance cb
    WHERE cb.supplier_id = sl.supplier_id
) t
ORDER BY sl.supplier_name, sl.supplier_id, 
    CASE t.row_type 
        WHEN 'opening_balance' THEN 1 
        WHEN 'movement' THEN 2 
        WHEN 'closing_balance' THEN 3 
    END, 
    t.created_at, t.document_id

$f$, p_schema_name, p_schema_name);

    RETURN QUERY EXECUTE sql
    USING p_supplier_id, p_date_from, p_date_to;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.patient_balance(p_schema text, p_patient_id bigint)
 RETURNS TABLE(patient_id bigint, patient_name text, first_name text, last_name text, primary_phone character varying, medical_card_no character varying, registered_at date, patient_status_id bigint, discount double precision, balance numeric, visits_count integer, last_visit date)
 LANGUAGE plpgsql
AS $function$
BEGIN
    RETURN QUERY EXECUTE format($sql$
        WITH patient_data AS (
            SELECT
                pt.id,
                pt.medical_card_no,
                pt.registered_at,
                pt.patient_status_id,
                pt.discount,
                pt.balance,
                pt.visits_count,
                pt.last_visit,
                u.first_name::text AS first_name,
                u.last_name::text AS last_name,
                (u.last_name || ' ' || u.first_name)::text AS patient_name
            FROM %I.patients pt
            JOIN core.users u ON u.id = pt.user_id
            WHERE pt.id = %L
        ),
        phones AS (
            SELECT patient_id, phone AS primary_phone
            FROM %I.phones
            WHERE is_primary = true
        )
        SELECT
            pd.id AS patient_id,
            pd.patient_name,
            pd.first_name,
            pd.last_name,
            ph.primary_phone,
            pd.medical_card_no,
            pd.registered_at,
            pd.patient_status_id,
            pd.discount,
            pd.balance,
            pd.visits_count,
            pd.last_visit
        FROM patient_data pd
        LEFT JOIN phones ph ON ph.patient_id = pd.id
    $sql$, p_schema, p_patient_id, p_schema);
END;
$function$
;
CREATE OR REPLACE FUNCTION core.patient_balance(p_schema text, p_patient_id bigint, p_filial_id bigint DEFAULT NULL::bigint, p_date_from date DEFAULT NULL::date, p_date_to date DEFAULT NULL::date)
 RETURNS TABLE(charged numeric, paid numeric, balance numeric)
 LANGUAGE plpgsql
 STABLE
AS $function$
            DECLARE
                sql TEXT;
            BEGIN
                sql := format($f$
                    SELECT
                        COALESCE(SUM(a.total_amount), 0) AS charged,
                        COALESCE(SUM(p.amount), 0)       AS paid,
                        COALESCE(SUM(a.total_amount), 0)
                          - COALESCE(SUM(p.amount), 0)   AS balance
                    FROM %I.acts a
                    LEFT JOIN %I.payments p
                        ON p.patient_id = a.patient_id
                       AND (p.act_id = a.id OR p.act_id IS NULL)
                    WHERE a.patient_id = $1
                      AND ($2 IS NULL OR a.filial_id = $2)
                      AND ($3 IS NULL OR a.act_date >= $3)
                      AND ($4 IS NULL OR a.act_date <= $4)
                $f$, p_schema, p_schema);

                RETURN QUERY EXECUTE sql
                    USING p_patient_id, p_filial_id, p_date_from, p_date_to;
            END;
            $function$
;
CREATE OR REPLACE FUNCTION core.patient_base_info(p_schema text, p_patient_id bigint)
 RETURNS TABLE(patient_id bigint, patient_name text, first_name text, last_name text, primary_phone character varying, medical_card_no character varying, registered_at date, patient_status_id bigint, discount double precision, visits_count integer, last_visit date)
 LANGUAGE plpgsql
AS $function$
BEGIN
    RETURN QUERY EXECUTE format($sql$
        WITH patient_data AS (
            SELECT
                pt.id,
                pt.medical_card_no,
                pt.registered_at,
                pt.patient_status_id,
                pt.discount,
                pt.visits_count,
                pt.last_visit,
                u.first_name::text AS first_name,
                u.last_name::text AS last_name,
                (u.last_name || ' ' || u.first_name)::text AS patient_name
            FROM %I.patients pt
            JOIN core.users u ON u.id = pt.user_id
            WHERE pt.id = %L
        ),
        phones AS (
            SELECT patient_id, phone AS primary_phone
            FROM %I.phones
            WHERE is_primary = true
        )
        SELECT
            pd.id AS patient_id,
            pd.patient_name,
            pd.first_name,
            pd.last_name,
            ph.primary_phone,
            pd.medical_card_no,
            pd.registered_at,
            pd.patient_status_id,
            pd.discount,
            pd.visits_count,
            pd.last_visit
        FROM patient_data pd
        LEFT JOIN phones ph ON ph.patient_id = pd.id
    $sql$, p_schema, p_patient_id, p_schema);
END;
$function$
;
CREATE OR REPLACE FUNCTION core.patient_base_info_full(p_schema text, p_patient_id bigint)
 RETURNS TABLE(patient_id bigint, patient_name text, first_name text, last_name text, primary_phone character varying, medical_card_no character varying, registered_at date, patient_status_id bigint, discount double precision, balance numeric, visits_count integer, last_visit date, created_at timestamp without time zone, updated_at timestamp without time zone, phone character varying, address character varying, birthday date, notice text, payment text, contact text, status_id bigint, important_info text, gender character varying)
 LANGUAGE plpgsql
AS $function$
BEGIN
    RETURN QUERY EXECUTE format($sql$
        WITH patient_data AS (
            SELECT
                pt.id,
                pt.medical_card_no,
                pt.registered_at,
                pt.patient_status_id,
                pt.discount,
                pt.balance,
                pt.visits_count,
                pt.last_visit,
                pt.created_at,
                pt.updated_at,
                pt.phone,
                pt.address,
                pt.birthday,
                pt.notice,
                pt.payment,
                pt.contact,
                pt.status_id,
                pt.important_info,
                pt.gender,
                u.first_name::text AS first_name,
                u.last_name::text AS last_name,
                (u.last_name || ' ' || u.first_name)::text AS patient_name
            FROM %I.patients pt
            JOIN core.users u ON u.id = pt.user_id
            WHERE pt.id = %L
        ),
        phones AS (
            SELECT patient_id, phone AS primary_phone
            FROM %I.phones
            WHERE is_primary = true
        )
        SELECT
            pd.id AS patient_id,
            pd.patient_name,
            pd.first_name,
            pd.last_name,
            ph.primary_phone,
            pd.medical_card_no,
            pd.registered_at,
            pd.patient_status_id,
            pd.discount,
            pd.balance,
            pd.visits_count,
            pd.last_visit,
            pd.created_at,
            pd.updated_at,
            pd.phone,
            pd.address,
            pd.birthday,
            pd.notice,
            pd.payment,
            pd.contact,
            pd.status_id,
            pd.important_info,
            pd.gender
        FROM patient_data pd
        LEFT JOIN phones ph ON ph.patient_id = pd.id
    $sql$, p_schema, p_patient_id, p_schema);
END;
$function$
;
CREATE OR REPLACE FUNCTION core.patients_with_balance(p_schema text, p_filial_id text DEFAULT NULL::text, p_patient_name text DEFAULT NULL::text, p_phone text DEFAULT NULL::text, p_limit text DEFAULT '50'::text, p_offset text DEFAULT '0'::text)
 RETURNS TABLE(patient_id bigint, patient_name text, filial_id bigint, balance numeric, primary_phone text, sum_acts numeric, sum_payments numeric)
 LANGUAGE plpgsql
AS $function$
        DECLARE
            v_sql text;
        BEGIN
            v_sql := 'WITH patient_data AS (
                SELECT 
                    p.id as patient_id,
                    u.name::text as patient_name,
                    ' || quote_nullable(p_filial_id) || '::bigint as filial_id,
                    (SELECT phone FROM ' || quote_ident(p_schema) || '.phones WHERE patient_id = p.id LIMIT 1)::text as primary_phone,
                    COALESCE((SELECT sum(total_amount) FROM ' || quote_ident(p_schema) || '.acts WHERE patient_id = p.id), 0) as sum_acts,
                    COALESCE((SELECT sum(amount) FROM ' || quote_ident(p_schema) || '.payments WHERE patient_id = p.id), 0) as sum_payments
                FROM ' || quote_ident(p_schema) || '.patients p
                JOIN core.users u ON u.id = p.user_id
                WHERE (' || quote_nullable(p_patient_name) || ' IS NULL OR u.name ILIKE ''%'' || ' || quote_nullable(p_patient_name) || ' || ''%'')
                  AND (' || quote_nullable(p_phone) || ' IS NULL OR p.id IN (SELECT pt.patient_id FROM ' || quote_ident(p_schema) || '.phones pt WHERE pt.phone LIKE ''%'' || ' || quote_nullable(p_phone) || ' || ''%''))
            )
            SELECT 
                patient_id, 
                patient_name, 
                filial_id, 
                (sum_payments - sum_acts) as balance, 
                primary_phone, 
                sum_acts, 
                sum_payments
            FROM patient_data
            LIMIT ' || quote_nullable(p_limit) || '::integer 
            OFFSET ' || quote_nullable(p_offset) || '::integer';
            
            RETURN QUERY EXECUTE v_sql;
        END;
        $function$
;
CREATE OR REPLACE FUNCTION core.patients_with_balance(p_schema text, p_filial_id text DEFAULT NULL::text, p_patient_name text DEFAULT NULL::text, p_phone text DEFAULT NULL::text, p_segment text DEFAULT NULL::text, p_limit text DEFAULT '50'::text, p_offset text DEFAULT '0'::text)
 RETURNS TABLE(patient_id bigint, patient_name text, first_name text, last_name text, filial_id bigint, balance numeric, primary_phone text, sum_acts numeric, sum_payments numeric, medical_card_no character varying, registered_at date, patient_status_id bigint, discount double precision, visits_count integer, last_visit date, important_info text)
 LANGUAGE plpgsql
AS $function$
DECLARE
    v_sql text;
BEGIN
    v_sql := format($sql$
        WITH patient_data AS (
            SELECT 
                p.id as patient_id,
                u.first_name::text as first_name,
                u.last_name::text as last_name,
                (u.last_name || ' ' || u.first_name)::text as patient_name,
                NULLif(%L, '')::bigint as filial_id,
                p.medical_card_no,
                p.registered_at,
                p.patient_status_id,
                p.discount,
                p.visits_count,
                p.last_visit,
                p.important_info::text as important_info, -- <--- Выбираем из таблицы пациентов
                (SELECT phone FROM %I.phones WHERE patient_id = p.id AND is_primary = true LIMIT 1)::text as primary_phone,
                COALESCE((SELECT sum(total_amount) FROM %I.acts WHERE patient_id = p.id), 0) as sum_acts,
                COALESCE((SELECT sum(amount) FROM %I.payments WHERE patient_id = p.id), 0) as sum_payments
            FROM %I.patients p
            JOIN core.users u ON u.id = p.user_id
            WHERE (%L IS NULL OR (u.last_name || ' ' || u.first_name) ILIKE '%%' || %L || '%%' OR u.first_name ILIKE '%%' || %L || '%%' OR u.last_name ILIKE '%%' || %L || '%%')
              AND (%L IS NULL OR p.id IN (SELECT pt.patient_id FROM %I.phones pt WHERE pt.phone LIKE '%%' || %L || '%%'))
        ),
        filtered_balance AS (
            SELECT 
                patient_id, 
                patient_name, 
                first_name,
                last_name,
                filial_id, 
                (sum_payments - sum_acts) as balance, 
                primary_phone, 
                sum_acts, 
                sum_payments,
                medical_card_no,
                registered_at,
                patient_status_id,
                discount,
                visits_count,
                last_visit,
                important_info -- <--- Протягиваем дальше
            FROM patient_data
        )
        SELECT *
        FROM filtered_balance
        WHERE (%L IS NOT NULL AND %L = 'debtors' AND balance < 0)
           OR (%L IS NULL OR %L != 'debtors')
        ORDER BY last_name ASC, first_name ASC
        LIMIT %s::integer 
        OFFSET %s::integer
    $sql$, 
    p_filial_id, 
    p_schema, 
    p_schema, 
    p_schema, 
    p_schema, 
    p_patient_name, p_patient_name, p_patient_name, p_patient_name, 
    p_phone, p_schema, p_phone, 
    p_segment, p_segment, p_segment, p_segment, 
    p_limit, 
    p_offset);
    
    RETURN QUERY EXECUTE v_sql;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.patients_with_balance_ordering(p_schema text, p_filial_id text DEFAULT NULL::text, p_patient_name text DEFAULT NULL::text, p_phone text DEFAULT NULL::text, p_segment text DEFAULT NULL::text, p_limit text DEFAULT '50'::text, p_offset text DEFAULT '0'::text)
 RETURNS TABLE(patient_id bigint, patient_name text, first_name text, last_name text, filial_id bigint, balance numeric, primary_phone text, sum_acts numeric, sum_payments numeric, medical_card_no character varying, registered_at date, patient_status_id bigint, discount double precision, visits_count integer, last_visit date, important_info text)
 LANGUAGE plpgsql
AS $function$
DECLARE
    v_sql text;
BEGIN
    v_sql := format($sql$
        WITH patient_data AS (
            SELECT 
                p.id as patient_id,
                u.first_name::text as first_name,
                u.last_name::text as last_name,
                (u.last_name || ' ' || u.first_name)::text as patient_name,
                NULLif(%L, '')::bigint as filial_id,
                p.medical_card_no,
                p.registered_at,
                p.patient_status_id,
                p.discount,
                p.visits_count,
                p.last_visit,
                p.important_info::text as important_info, -- <--- Выбираем из таблицы пациентов
                (SELECT phone FROM %I.phones WHERE patient_id = p.id AND is_primary = true LIMIT 1)::text as primary_phone,
                COALESCE((SELECT sum(total_amount) FROM %I.acts WHERE patient_id = p.id), 0) as sum_acts,
                COALESCE((SELECT sum(amount) FROM %I.payments WHERE patient_id = p.id), 0) as sum_payments
            FROM %I.patients p
            JOIN core.users u ON u.id = p.user_id
            WHERE (%L IS NULL OR (u.last_name || ' ' || u.first_name) ILIKE '%%' || %L || '%%' OR u.first_name ILIKE '%%' || %L || '%%' OR u.last_name ILIKE '%%' || %L || '%%')
              AND (%L IS NULL OR p.id IN (SELECT pt.patient_id FROM %I.phones pt WHERE pt.phone LIKE '%%' || %L || '%%'))
        ),
        filtered_balance AS (
            SELECT 
                patient_id, 
                patient_name, 
                first_name,
                last_name,
                filial_id, 
                (sum_payments - sum_acts) as balance, 
                primary_phone, 
                sum_acts, 
                sum_payments,
                medical_card_no,
                registered_at,
                patient_status_id,
                discount,
                visits_count,
                last_visit,
                important_info -- <--- Протягиваем дальше
            FROM patient_data
        )
        SELECT *
        FROM filtered_balance
        WHERE (%L IS NOT NULL AND %L = 'debtors' AND balance < 0)
           OR (%L IS NULL OR %L != 'debtors')
        ORDER BY last_name ASC, first_name ASC
        LIMIT %s::integer 
        OFFSET %s::integer
    $sql$, 
    p_filial_id, 
    p_schema, 
    p_schema, 
    p_schema, 
    p_schema, 
    p_patient_name, p_patient_name, p_patient_name, p_patient_name, 
    p_phone, p_schema, p_phone, 
    p_segment, p_segment, p_segment, p_segment, 
    p_limit, 
    p_offset);
    
    RETURN QUERY EXECUTE v_sql;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.post_invoice(p_schema text, p_invoice_id bigint)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
    r record;

    v_invoice_id bigint;
    v_batch_id bigint;
    v_already_posted boolean;
    v_invalid_items boolean;

    v_items_count integer := 0;

    v_batch_count bigint;
    v_batch_index bigint;

    v_batch_qty numeric;
    v_batch_fact_qty numeric;

    v_batch_cost numeric;
    v_batch_price numeric;
    v_batch_uses numeric;

    v_total_cents numeric;
    v_base_cents numeric;
    v_extra_cents numeric;

    v_total_qty_units numeric;
    v_base_qty_units numeric;
    v_extra_qty_units numeric;

BEGIN

    --------------------------------------------------
    -- 1. Validate schema
    --------------------------------------------------

    IF p_schema IS NULL
       OR p_schema !~ '^clinic_[1-9][0-9]*$'
    THEN
        RAISE EXCEPTION
            'Invalid clinic schema: %', p_schema;
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_namespace
        WHERE nspname = p_schema
    ) THEN
        RAISE EXCEPTION
            'Clinic schema does not exist: %', p_schema;
    END IF;

    --------------------------------------------------
    -- 2. Lock incoming invoice
    --------------------------------------------------

    EXECUTE format(
        'SELECT id
         FROM %I.invoices
         WHERE id = $1
           AND document_type = ''income''
         FOR UPDATE',
        p_schema
    )
    INTO v_invoice_id
    USING p_invoice_id;

    IF v_invoice_id IS NULL THEN
        RAISE EXCEPTION
            'Incoming invoice % does not exist',
            p_invoice_id;
    END IF;

    --------------------------------------------------
    -- 3. Prevent duplicate posting
    --------------------------------------------------

    EXECUTE format(
        $sql$
        SELECT EXISTS (
            SELECT 1
            FROM %1$I.store_batches
            WHERE source_type = 'income'
              AND source_id = $1

            UNION ALL

            SELECT 1
            FROM %1$I.store_movements
            WHERE document_type = 'income'
              AND document_id = $1
        )
        $sql$,
        p_schema
    )
    INTO v_already_posted
    USING p_invoice_id;

    IF v_already_posted THEN
        RAISE EXCEPTION
            'Invoice % has already generated stock movements',
            p_invoice_id;
    END IF;

    --------------------------------------------------
    -- 4. Validate kit hierarchy
    --------------------------------------------------

    EXECUTE format(
        $sql$
        SELECT EXISTS (
            SELECT 1
            FROM %1$I.invoice_items ii

            LEFT JOIN %1$I.materials m
                ON m.id = ii.material_id

            LEFT JOIN %1$I.invoice_items parent
                ON parent.id = ii.parent_item_id
               AND parent.invoice_id = ii.invoice_id

            WHERE ii.invoice_id = $1
              AND (
                  m.id IS NULL

                  OR ii.is_kit IS DISTINCT FROM m.is_kit

                  OR (
                      ii.parent_item_id IS NOT NULL
                      AND (
                          parent.id IS NULL
                          OR parent.is_kit IS NOT TRUE
                          OR parent.parent_item_id IS NOT NULL
                          OR ii.is_kit IS TRUE
                      )
                  )
              )
        )
        $sql$,
        p_schema
    )
    INTO v_invalid_items
    USING p_invoice_id;

    IF v_invalid_items THEN
        RAISE EXCEPTION
            'Invoice % contains invalid kit hierarchy',
            p_invoice_id;
    END IF;

    --------------------------------------------------
    -- 5. Validate item values
    --------------------------------------------------

    EXECUTE format(
        $sql$
        SELECT EXISTS (
            SELECT 1
            FROM %I.invoice_items
            WHERE invoice_id = $1
              AND (
                  qty IS NULL
                  OR qty <= 0
                  OR qty::text IN (
                      'NaN', 'Infinity', '-Infinity'
                  )

                  OR total IS NULL
                  OR total < 0
                  OR total::text IN (
                      'NaN', 'Infinity', '-Infinity'
                  )

                  OR (
                      NOT is_kit
                      AND (
                          fact_qty IS NULL
                          OR fact_qty <= 0
                          OR fact_qty::text IN (
                              'NaN', 'Infinity', '-Infinity'
                          )
                      )
                  )
              )
        )
        $sql$,
        p_schema
    )
    INTO v_invalid_items
    USING p_invoice_id;

    IF v_invalid_items THEN
        RAISE EXCEPTION
            'Invoice % contains invalid item values',
            p_invoice_id;
    END IF;

    --------------------------------------------------
    -- 6. Validate kit totals
    --------------------------------------------------

    EXECUTE format(
        $sql$
        SELECT EXISTS (
            SELECT 1
            FROM %1$I.invoice_items kit

            LEFT JOIN %1$I.invoice_items child
                ON child.parent_item_id = kit.id
               AND child.invoice_id = kit.invoice_id

            WHERE kit.invoice_id = $1
              AND kit.is_kit = true

            GROUP BY kit.id, kit.total

            HAVING COUNT(child.id) = 0
                OR COALESCE(SUM(child.total), 0)
                   <> kit.total
        )
        $sql$,
        p_schema
    )
    INTO v_invalid_items
    USING p_invoice_id;

    IF v_invalid_items THEN
        RAISE EXCEPTION
            'Invoice % contains empty kits or invalid kit totals',
            p_invoice_id;
    END IF;

    --------------------------------------------------
    -- 7. Read physical stock items
    --------------------------------------------------

    FOR r IN EXECUTE format(
        $sql$
        SELECT
            ii.id,
            ii.material_id,
            ii.qty,
            ii.fact_qty,
            ii.total,
            ii.expiry_date,

            i.store_id,
            i.invoice_date,
            i.supplier_id,

            m.is_instrument,
            m.expected_uses,
            m.producer_id

        FROM %1$I.invoice_items ii

        JOIN %1$I.invoices i
            ON i.id = ii.invoice_id

        JOIN %1$I.materials m
            ON m.id = ii.material_id

        WHERE ii.invoice_id = $1
          AND ii.is_kit = false

        ORDER BY ii.material_id, ii.id
        $sql$,
        p_schema
    )
    USING p_invoice_id

    LOOP

        v_items_count := v_items_count + 1;

        --------------------------------------------------
        -- 8. Determine number of batches
        --------------------------------------------------

        IF r.is_instrument IS TRUE THEN

            IF r.expected_uses IS NULL
               OR r.expected_uses <= 0
            THEN
                RAISE EXCEPTION
                    'Instrument % has invalid expected uses',
                    r.material_id;
            END IF;

            IF r.fact_qty <> TRUNC(r.fact_qty) THEN
                RAISE EXCEPTION
                    'Instrument quantity must be integer: item %',
                    r.id;
            END IF;

            v_batch_count := r.fact_qty::bigint;

        ELSE

            v_batch_count := 1;

        END IF;

        --------------------------------------------------
        -- 9. Distribute exact cost in cents
        --------------------------------------------------

        v_total_cents := r.total * 100;

        v_base_cents :=
            FLOOR(v_total_cents / v_batch_count);

        v_extra_cents :=
            MOD(v_total_cents, v_batch_count);

        --------------------------------------------------
        -- 10. Distribute package quantity
        --     with precision of four decimal places
        --------------------------------------------------

        v_total_qty_units := r.qty * 10000;

        v_base_qty_units :=
            FLOOR(v_total_qty_units / v_batch_count);

        v_extra_qty_units :=
            MOD(v_total_qty_units, v_batch_count);

        --------------------------------------------------
        -- 11. Create individual batches
        --------------------------------------------------

        v_batch_index := 1;

        WHILE v_batch_index <= v_batch_count LOOP

            ----------------------------------------------
            -- Exact batch cost
            ----------------------------------------------

            v_batch_cost := (
                v_base_cents
                + CASE
                    WHEN v_batch_index <= v_extra_cents
                    THEN 1
                    ELSE 0
                  END
            ) / 100;

            ----------------------------------------------
            -- Package quantity
            ----------------------------------------------

            v_batch_qty := (
                v_base_qty_units
                + CASE
                    WHEN v_batch_index <= v_extra_qty_units
                    THEN 1
                    ELSE 0
                  END
            ) / 10000;

            ----------------------------------------------
            -- Physical quantity and resource
            ----------------------------------------------

            IF r.is_instrument IS TRUE THEN

                v_batch_fact_qty := 1;
                v_batch_uses := r.expected_uses;

            ELSE

                v_batch_fact_qty := r.fact_qty;
                v_batch_uses := NULL;

            END IF;

            ----------------------------------------------
            -- Purchase cost per physical unit
            ----------------------------------------------

            v_batch_price := ROUND(
                v_batch_cost / v_batch_fact_qty,
                8
            );

            ----------------------------------------------
            -- Create batch with zero initial balances
            ----------------------------------------------

            EXECUTE format(
                $sql$
                INSERT INTO %I.store_batches (
                    store_id,
                    material_id,
                    invoice_id,
                    arrived_at,

                    qty,
                    qty_left,

                    fact_qty,
                    fact_qty_left,

                    price_per_unit,

                    cost_total,
                    cost_left,

                    source_type,
                    source_id,
                    source_item_id,

                    supplier_id,
                    producer_id,

                    uses_total,
                    uses_left,

                    expiry_date,

                    created_at,
                    updated_at
                )
                VALUES (
                    $1,
                    $2,
                    $3,
                    $4,

                    $5,
                    0,

                    $6,
                    0,

                    $7,

                    $8,
                    0,

                    'income',
                    $3,
                    $9,

                    $10,
                    $11,

                    $12,
                    CASE
                        WHEN $12 IS NULL THEN NULL
                        ELSE 0
                    END,

                    $13,

                    now(),
                    now()
                )
                RETURNING id
                $sql$,
                p_schema
            )
            INTO v_batch_id
            USING
                r.store_id,
                r.material_id,
                p_invoice_id,
                r.invoice_date,

                v_batch_qty,
                v_batch_fact_qty,

                v_batch_price,
                v_batch_cost,

                r.id,
                r.supplier_id,
                r.producer_id,

                v_batch_uses,
                r.expiry_date;

            ----------------------------------------------
            -- Apply stock movement
            ----------------------------------------------

            PERFORM core.apply_store_movement(
                p_schema,
                r.store_id,
                r.material_id,
                v_batch_id,

                1,

                v_batch_qty,
                v_batch_fact_qty,
                COALESCE(v_batch_uses, 0),
                v_batch_cost,

                'income',
                p_invoice_id,
                r.id,
                r.expiry_date
            );

            v_batch_index := v_batch_index + 1;

        END LOOP;

    END LOOP;

    --------------------------------------------------
    -- 12. Reject empty invoice
    --------------------------------------------------

    IF v_items_count = 0 THEN
        RAISE EXCEPTION
            'Invoice % has no physical stock items',
            p_invoice_id;
    END IF;

END;
$function$
;
CREATE OR REPLACE FUNCTION core.post_opening_balance(p_schema text, p_opening_balance_id bigint)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
    r record;
BEGIN
    FOR r IN
        EXECUTE format(
            'SELECT
                obi.id,
                obi.material_id,
                obi.qty,
                obi.fact_qty,
                obi.price_per_unit,
                ob.store_id,
                ob.doc_date
             FROM %I.opening_balance_items obi
             JOIN %I.opening_balances ob
               ON ob.id = obi.opening_balance_id
             WHERE obi.opening_balance_id = $1',
            p_schema, p_schema
        )
        USING p_opening_balance_id
    LOOP
        PERFORM core.create_batch_and_move(
            p_schema,
            r.store_id,
            r.material_id,
            p_opening_balance_id,
            r.id,
            r.doc_date,
            r.qty,
            r.fact_qty,
            r.price_per_unit,
            'opening_balance'
        );
    END LOOP;
END;
$function$
;
CREATE OR REPLACE FUNCTION core.write_off_pricing(p_schema text, p_store_id bigint, p_pricing_id bigint, p_source_id bigint)
 RETURNS void
 LANGUAGE plpgsql
AS $function$
DECLARE
    pi record;
    b record;
    v_qty_to_write_off numeric(12,4);
    v_uses_to_write_off numeric(12,4);
    v_deduct numeric(12,4);
BEGIN
    -- Перебираем все позиции калькуляции для данной услуги
    FOR pi IN
        SELECT 
            pi.id as pricing_item_id,
            pi.material_id,
            pi.quantity,
            m.is_instrument,
            m.name as material_name
        FROM clinic_1.pricing_items pi
        JOIN clinic_1.materials m ON m.id = pi.material_id
        WHERE pi.pricing_id = p_pricing_id
    LOOP
        
        -----------------------------------------------------------------
        -- СЦЕНАРИЙ А: Инструмент (списание ресурса uses_left)
        -----------------------------------------------------------------
        IF pi.is_instrument = true THEN
            v_uses_to_write_off := pi.quantity; -- Количество использований (обычно 1)
            
            -- Ищем партии инструмента по FIFO, где еще остался ресурс
            FOR b IN 
                SELECT id, uses_left, price_per_unit
                FROM clinic_1.store_batches
                WHERE store_id = p_store_id 
                  AND material_id = pi.material_id
                  AND uses_left > 0
                ORDER BY arrived_at ASC, id ASC
            LOOP
                EXIT WHEN v_uses_to_write_off <= 0;
                
                -- Сколько можем списать из текущей партии
                v_deduct := LEAST(b.uses_left, v_uses_to_write_off);
                
                -- Обновляем остаток ресурса в партии
                UPDATE clinic_1.store_batches
                SET uses_left = uses_left - v_deduct,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = b.id;
                
                -- Логируем движение (если у вас отдельная логика для инструментов или через apply_store_movement)
                -- Передаем отрицательное значение для списания
                PERFORM core.apply_store_movement(
                    p_schema,
                    p_store_id,
                    pi.material_id,
                    b.id,
                    -1, -- направление движения (расход)
                    v_deduct, -- количество потраченного ресурса/штук
                    v_deduct,
                    'service_write_off',
                    p_source_id,
                    pi.pricing_item_id,
                    b.price_per_unit
                );
                
                v_uses_to_write_off := v_uses_to_write_off - v_deduct;
            END LOOP;
            
            IF v_uses_to_write_off > 0 THEN
                RAISE WARNING 'Недостаточно ресурса инструментов для материала ID % (нехватка: %)', pi.material_id, v_uses_to_write_off;
            END IF;

        -----------------------------------------------------------------
        -- СЦЕНАРИЙ Б: Обычный расходный материал (списание qty_left и fact_qty_left)
        -----------------------------------------------------------------
        ELSE
            v_qty_to_write_off := pi.quantity;
            
            -- Ищем партии расходников по FIFO, где есть остаток
            FOR b IN 
                SELECT id, qty_left, fact_qty_left, price_per_unit
                FROM clinic_1.store_batches
                WHERE store_id = p_store_id 
                  AND material_id = pi.material_id
                  AND qty_left > 0
                ORDER BY arrived_at ASC, id ASC
            LOOP
                EXIT WHEN v_qty_to_write_off <= 0;
                
                -- Сколько можем списать из этой партии
                v_deduct := LEAST(b.qty_left, v_qty_to_write_off);
                
                -- Обновляем остатки в партии
                UPDATE clinic_1.store_batches
                SET qty_left = qty_left - v_deduct,
                    fact_qty_left = fact_qty_left - v_deduct, -- пропорционально или полностью факту
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = b.id;
                
                -- Логируем расход через движение склада
                PERFORM core.apply_store_movement(
                    p_schema,
                    p_store_id,
                    pi.material_id,
                    b.id,
                    -1, -- расход
                    v_deduct,
                    v_deduct,
                    'service_write_off',
                    p_source_id,
                    pi.pricing_item_id,
                    b.price_per_unit
                );
                
                v_qty_to_write_off := v_qty_to_write_off - v_deduct;
            END LOOP;
            
            IF v_qty_to_write_off > 0 THEN
                RAISE WARNING 'Недостаточно остатка расходного материала ID % на складе (нехватка: %)', pi.material_id, v_qty_to_write_off;
            END IF;
            
        END IF;

    END LOOP;
END;
$function$
;

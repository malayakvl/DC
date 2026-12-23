
-- 04_inventory.sql
-- Tenant schema must be selected by the caller.
-- Foreign keys and additional indexes are installed separately.

CREATE TABLE stores (
                        id bigserial NOT NULL,
                        name character varying(255) NOT NULL,
                        address text,
                        uraddress text,
                        phone character varying(20),
                        user_id bigint,
                        filial_id bigint,
                        clinic_id bigint NOT NULL,
                        created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                        updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                        is_main boolean DEFAULT false,
                        CONSTRAINT stores_pkey PRIMARY KEY (id)
);

CREATE TABLE store_batches (
                               id bigserial NOT NULL,
                               store_id bigint NOT NULL,
                               material_id bigint NOT NULL,
                               invoice_id bigint,
                               arrived_at date NOT NULL,
                               qty numeric(12,4) NOT NULL,
                               qty_left numeric(12,4) NOT NULL,
                               fact_qty numeric(12,4) NOT NULL,
                               fact_qty_left numeric(12,4) NOT NULL,
                               price_per_unit numeric(20,8) NOT NULL,
                               source_type character varying(255),
                               source_id bigint,
                               source_item_id bigint,
                               created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                               updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                               supplier_id bigint,
                               uses_total numeric(12,4),
                               uses_left numeric(12,4),
                               producer_id bigint,
                               parent_batch_id bigint,
                               expiry_date date,
                               cost_total numeric(16,2) NOT NULL,
                               cost_left numeric(16,2) NOT NULL,

                               CONSTRAINT store_batches_pkey
                                   PRIMARY KEY (id),

                               CONSTRAINT store_batches_identity_unique
                                   UNIQUE (id, store_id, material_id),

                               CONSTRAINT store_batches_cost_check CHECK (
                                   price_per_unit >= 0
                                       AND cost_total >= 0
                                       AND cost_left >= 0
                                       AND cost_left <= cost_total
                                   ),

                               CONSTRAINT store_batches_exhausted_check CHECK (
                                   fact_qty_left > 0
                                       OR (
                                       qty_left = 0
                                           AND cost_left = 0
                                           AND COALESCE(uses_left, 0) = 0
                                       )
                                   ),

                               CONSTRAINT store_batches_quantity_check CHECK (
                                   qty >= 0
                                       AND qty_left >= 0
                                       AND qty_left <= qty
                                       AND fact_qty > 0
                                       AND fact_qty_left >= 0
                                       AND fact_qty_left <= fact_qty
                                   ),

                               CONSTRAINT store_batches_resource_cost_check CHECK (
                                   uses_left IS NULL
                                       OR uses_left > 0
                                       OR cost_left = 0
                               ),

                               CONSTRAINT store_batches_resource_check CHECK (
                                   (
                                       uses_total IS NULL
                                           AND uses_left IS NULL
                                       )
                                       OR (
                                       uses_total IS NOT NULL
                                           AND uses_left IS NOT NULL
                                           AND uses_total > 0
                                           AND uses_left >= 0
                                           AND uses_left <= uses_total
                                       )
                                   )
);

CREATE TABLE store_balances (
                                store_id bigint NOT NULL,
                                material_id bigint NOT NULL,
                                qty numeric(12,4) DEFAULT 0 NOT NULL,
                                fact_qty numeric(12,4) DEFAULT 0 NOT NULL,
                                updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,

                                CONSTRAINT store_balances_pkey
                                    PRIMARY KEY (store_id, material_id),

                                CONSTRAINT store_balances_quantity_check CHECK (
                                    qty >= 0
                                        AND fact_qty >= 0
                                    )
);

CREATE TABLE store_movements (
                                 id bigserial NOT NULL,
                                 store_id bigint NOT NULL,
                                 material_id bigint NOT NULL,
                                 batch_id bigint NOT NULL,
                                 direction smallint NOT NULL,
                                 qty numeric(12,4) NOT NULL,
                                 fact_qty numeric(12,4) NOT NULL,
                                 document_type character varying(50),
                                 document_id bigint,
                                 act_item_id bigint,
                                 created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                 updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                 price_per_unit numeric(20,8) NOT NULL,
                                 expiry_date date,
                                 cost_amount numeric(16,2) NOT NULL,
                                 uses_qty numeric(12,4) NOT NULL,

                                 CONSTRAINT store_movements_pkey
                                     PRIMARY KEY (id),

                                 CONSTRAINT store_movements_cost_check CHECK (
                                     price_per_unit >= 0
                                         AND cost_amount >= 0
                                     ),

                                 CONSTRAINT store_movements_direction_check CHECK (
                                     direction IN (-1, 1)
                                     ),

                                 CONSTRAINT store_movements_quantity_check CHECK (
                                     qty >= 0
                                         AND fact_qty >= 0
                                         AND uses_qty >= 0
                                         AND (
                                         qty > 0
                                             OR fact_qty > 0
                                             OR uses_qty > 0
                                         )
                                     )
);

CREATE TABLE store_material_settings (
                                         id bigint GENERATED BY DEFAULT AS IDENTITY,
                                         store_id bigint NOT NULL,
                                         material_id bigint NOT NULL,
                                         min_qty numeric(12,4),
                                         min_fact_qty numeric(12,4),
                                         min_uses_left numeric(12,4),
                                         is_monitored boolean DEFAULT true NOT NULL,
                                         analysis_days integer DEFAULT 30 NOT NULL,
                                         lead_time_days integer DEFAULT 7 NOT NULL,
                                         safety_days integer DEFAULT 3 NOT NULL,
                                         created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                         updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,

                                         CONSTRAINT store_material_settings_pkey
                                             PRIMARY KEY (id),

                                         CONSTRAINT store_material_settings_unique
                                             UNIQUE (store_id, material_id),

                                         CONSTRAINT sms_analysis_days_check CHECK (
                                             analysis_days >= 1
                                                 AND analysis_days <= 365
                                             ),

                                         CONSTRAINT sms_lead_time_days_check CHECK (
                                             lead_time_days >= 0
                                                 AND lead_time_days <= 365
                                             ),

                                         CONSTRAINT sms_safety_days_check CHECK (
                                             safety_days >= 0
                                                 AND safety_days <= 365
                                             ),

                                         CONSTRAINT sms_thresholds_check CHECK (
                                             min_qty >= 0
                                                 AND min_fact_qty >= 0
                                                 AND min_uses_left >= 0
                                             )
);

COMMENT ON TABLE store_material_settings IS
    'Налаштування контролю та прогнозування залишків матеріалів по складах';

COMMENT ON COLUMN store_material_settings.min_qty IS
    'Мінімальний залишок в одиницях пакування. NULL — не контролюється';

COMMENT ON COLUMN store_material_settings.min_fact_qty IS
    'Мінімальний залишок у фактичних одиницях вимірювання. NULL — не контролюється';

COMMENT ON COLUMN store_material_settings.min_uses_left IS
    'Мінімальний залишковий ресурс інструментів. NULL — не контролюється';

COMMENT ON COLUMN store_material_settings.is_monitored IS
    'Ознака активного контролю залишків';

COMMENT ON COLUMN store_material_settings.analysis_days IS
    'Період аналізу споживання в календарних днях';

COMMENT ON COLUMN store_material_settings.lead_time_days IS
    'Очікуваний термін постачання в днях';

COMMENT ON COLUMN store_material_settings.safety_days IS
    'Додатковий страховий запас у днях';

CREATE TABLE displacements (
                               id bigserial NOT NULL,
                               filial_id bigint NOT NULL,
                               store_from_id bigint,
                               store_to_id bigint,
                               disp_number character varying(100),
                               disp_date timestamp without time zone NOT NULL,
                               status character varying(50) DEFAULT 'draft'::character varying,
                               created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                               updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                               CONSTRAINT displacements_pkey PRIMARY KEY (id)
);

CREATE TABLE displacement_items (
                                    id bigserial NOT NULL,
                                    displacement_id bigint NOT NULL,
                                    material_id bigint NOT NULL,
                                    qty numeric(12,2) NOT NULL,
                                    pack_qty numeric(12,2) DEFAULT 1,
                                    fact_qty numeric(12,2) DEFAULT 0,
                                    unit_id bigint,
                                    pack_unit_id bigint,
                                    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                    CONSTRAINT displacement_items_pkey PRIMARY KEY (id)
);

CREATE TABLE opening_balances (
                                  id bigserial NOT NULL,
                                  filial_id bigint NOT NULL,
                                  store_id bigint NOT NULL,
                                  doc_number character varying(50),
                                  doc_date timestamp without time zone NOT NULL,
                                  comment text,
                                  status character varying(50) DEFAULT 'draft'::character varying,
                                  created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                  updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                  customer_id bigint,
                                  CONSTRAINT opening_balances_pkey PRIMARY KEY (id)
);

CREATE TABLE opening_balance_items (
                                       id bigserial NOT NULL,
                                       opening_balance_id bigint NOT NULL,
                                       material_id bigint NOT NULL,
                                       qty numeric(12,2) DEFAULT 0 NOT NULL,
                                       pack_qty numeric(12,2) DEFAULT 1,
                                       fact_qty numeric(12,2) DEFAULT 0,
                                       price numeric(12,2) DEFAULT 0,
                                       total numeric(12,2) DEFAULT 0,
                                       unit_id bigint,
                                       pack_unit_id bigint,
                                       created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                       updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                       price_per_unit numeric(12,2),
                                       CONSTRAINT opening_balance_items_pkey PRIMARY KEY (id)
);


CREATE TABLE inventories (
    id bigint GENERATED BY DEFAULT AS IDENTITY,
    filial_id bigint NOT NULL,
    store_id bigint NOT NULL,
    document_number varchar(50) NOT NULL,
    document_date timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    inventory_type varchar(20) NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'draft',
    snapshot_at timestamp without time zone,
    comment text,
    created_by bigint NOT NULL,
    posted_by bigint,
    posted_at timestamp without time zone,
    created_at timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT inventories_pkey PRIMARY KEY (id),
    CONSTRAINT inventories_type_check
        CHECK (inventory_type IN ('full', 'partial')),
    CONSTRAINT inventories_status_check
        CHECK (status IN ('draft', 'posted')),
    CONSTRAINT inventories_number_check
        CHECK (btrim(document_number) <> ''),
    CONSTRAINT inventories_posting_check CHECK (
        (status = 'draft' AND posted_at IS NULL AND posted_by IS NULL)
        OR
        (status = 'posted' AND posted_at IS NOT NULL
            AND posted_by IS NOT NULL AND snapshot_at IS NOT NULL)
    ),
    CONSTRAINT inventories_dates_check CHECK (
        document_date >= created_at
        AND updated_at >= created_at
        AND (snapshot_at IS NULL OR snapshot_at >= created_at)
        AND (posted_at IS NULL OR (
            posted_at >= snapshot_at AND posted_at = document_date
        ))
    )
);

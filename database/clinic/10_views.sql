-- 10_views.sql
-- Run after tables, constraints and indexes with the target clinic search_path.

CREATE VIEW store_movements_report AS
 SELECT sm.id AS movement_id,
    sm.store_id,
    sm.material_id,
    sm.batch_id,
    sb.qty AS batch_qty,
    sb.qty_left AS batch_qty_left,
    sb.fact_qty AS batch_fact_qty,
    sb.fact_qty_left AS batch_fact_qty_left,
    sm.expiry_date,
    sm.direction,
    sm.qty AS package_qty,
        CASE
            WHEN (mat.is_instrument AND ((sm.document_type)::text = 'act_write_off'::text)) THEN (0)::numeric
            WHEN mat.is_instrument THEN sm.qty
            ELSE sm.fact_qty
        END AS movement_qty,
    sm.fact_qty AS movement_fact_qty,
    u.name AS unit_name,
    wu.name AS weight_unit_name,
    sm.document_type,
    sm.document_id,
    sm.act_item_id,
    sm.price_per_unit,
    sm.created_at,
    COALESCE(( SELECT invoices.invoice_date
           FROM invoices
          WHERE ((invoices.id = sm.document_id) AND ((sm.document_type)::text = ANY (ARRAY[('income'::character varying)::text, ('expense'::character varying)::text, ('transfer'::character varying)::text, ('invoice'::character varying)::text, ('balance'::character varying)::text])))), ( SELECT displacements.disp_date
           FROM displacements
          WHERE ((displacements.id = sm.document_id) AND ((sm.document_type)::text = 'displacement'::text))), ( SELECT opening_balances.doc_date
           FROM opening_balances
          WHERE ((opening_balances.id = sm.document_id) AND ((sm.document_type)::text = 'opening_balance'::text))), sm.created_at) AS document_date
   FROM ((((store_movements sm
     JOIN store_batches sb ON ((sb.id = sm.batch_id)))
     JOIN materials mat ON ((mat.id = sm.material_id)))
     LEFT JOIN units u ON ((u.id = mat.unit_id)))
     LEFT JOIN units wu ON ((wu.id = mat.weightunit_id)));

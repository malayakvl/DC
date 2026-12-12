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

CREATE TABLE store_materials (
    id bigserial NOT NULL,
    doc_date timestamp without time zone,
    document_type character varying(255),
    document_id bigint,
    store_id bigint,
    material_id bigint,
    producer_id bigint,
    qty double precision,
    store_qty double precision,
    unit_id bigint,
    fact_qty double precision,
    store_fact_qty double precision,
    fact_unit_id bigint,
    price_per_unit double precision,
    pack_qty double precision,
    pack_unit_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT store_materials_pkey PRIMARY KEY (id)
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
    price_per_unit numeric(12,4) NOT NULL,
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
    CONSTRAINT store_batches_pkey PRIMARY KEY (id)
);

CREATE TABLE store_balances (
    store_id bigint NOT NULL,
    material_id bigint NOT NULL,
    qty numeric(12,4) DEFAULT 0 NOT NULL,
    fact_qty numeric(12,4) DEFAULT 0 NOT NULL,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT store_balances_pkey PRIMARY KEY (store_id, material_id)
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
    price_per_unit numeric(12,4),
    expiry_date date,
    CONSTRAINT store_movements_pkey PRIMARY KEY (id)
);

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

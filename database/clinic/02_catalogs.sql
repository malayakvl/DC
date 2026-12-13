-- Tenant catalogs. Execute with tenant-only search_path inside a transaction.
-- Foreign keys and secondary indexes are installed separately.
-- No seed data. Column definitions follow clinic_1_structure.sql.

CREATE TABLE currencies (
    id bigserial NOT NULL,
    name character varying(10) NOT NULL,
    symbol character varying(3) DEFAULT NULL::character varying,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT currencies_pkey PRIMARY KEY (id)
);

CREATE TABLE currency_exchanges (
    id bigserial NOT NULL,
    clinic_id bigint NOT NULL,
    currency_id bigint NOT NULL,
    rate_value numeric(10,4) NOT NULL,
    rate_date timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT currency_exchanges_pkey PRIMARY KEY (id)
);

CREATE TABLE material_categories (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    special boolean,
    percent double precision DEFAULT 0,
    parent_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT material_categories_pkey PRIMARY KEY (id)
);

CREATE TABLE producers (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    percent double precision DEFAULT 0,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT producers_pkey PRIMARY KEY (id)
);

CREATE TABLE suppliers (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    contact_name character varying(255),
    email character varying(255),
    phone character varying(50),
    address text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    edrpou character varying(255),
    bank_number character varying(255),
    CONSTRAINT suppliers_pkey PRIMARY KEY (id)
);

CREATE TABLE units (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    unit_qty integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    code character varying(255),
    short_name character varying(255),
    classification character varying(255),
    CONSTRAINT units_pkey PRIMARY KEY (id)
);

CREATE TABLE sizes (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    clinic_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT sizes_pkey PRIMARY KEY (id)
);

CREATE TABLE taxes (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    rate double precision NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT taxes_pkey PRIMARY KEY (id)
);

CREATE TABLE materials (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    category_id bigint NOT NULL,
    producer_id bigint NOT NULL,
    unit_id bigint NOT NULL,
    weight numeric(10,3),
    weightunit_id bigint,
    price numeric(12,2) DEFAULT 0,
    retail_price numeric(12,2) DEFAULT 0,
    percent numeric(6,2) DEFAULT 0,
    price_per_unit numeric(12,4) DEFAULT 0,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    articul character varying(255),
    image character varying(255),
    is_instrument boolean DEFAULT false NOT NULL,
    expected_uses integer,
    CONSTRAINT materials_pkey PRIMARY KEY (id)
);

CREATE TABLE service_categories (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    special boolean,
    parent_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT service_categories_pkey PRIMARY KEY (id)
);

CREATE TABLE services (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    price numeric(10,2) DEFAULT 0.00,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT services_pkey PRIMARY KEY (id)
);

CREATE TABLE service_components (
    id bigserial NOT NULL,
    service_id bigint NOT NULL,
    component_type character varying(50) NOT NULL,
    component_id bigint,
    qty numeric(12,2) DEFAULT 1,
    price numeric(12,2) DEFAULT 0,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT service_components_pkey PRIMARY KEY (id)
);

CREATE TABLE price_categories (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT price_categories_pkey PRIMARY KEY (id)
);

CREATE TABLE pricings (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    price numeric(10,2),
    category_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    total_price numeric(10,2),
    duration numeric(10,2),
    CONSTRAINT pricings_pkey PRIMARY KEY (id)
);

CREATE TABLE pricing_items (
    id bigserial NOT NULL,
    pricing_id bigint NOT NULL,
    material_id bigint,
    quantity numeric(10,2),
    unit_id bigint,
    price numeric(10,2),
    total numeric(10,2),
    mark_up double precision DEFAULT 0,
    base_price numeric(10,2),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pricing_items_pkey PRIMARY KEY (id)
);

CREATE TABLE payment_methods (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    currency_id bigint,
    bank_account character varying(255),
    CONSTRAINT payment_methods_pkey PRIMARY KEY (id)
);

CREATE TABLE patient_discount_statuses (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    discount double precision DEFAULT 0 NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT patient_discount_statuses_pkey PRIMARY KEY (id)
);

CREATE TABLE visit_schedule_statuses (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    color character varying(255),
    CONSTRAINT patient_statuses_pkey PRIMARY KEY (id)
);

CREATE TABLE invoice_statuses (
    id bigserial NOT NULL,
    name character varying(100) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT invoice_statuses_pkey PRIMARY KEY (id)
);

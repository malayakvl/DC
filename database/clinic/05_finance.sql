-- 05_finance.sql
-- Tenant schema must be selected by the caller.
-- Foreign keys and additional indexes are installed separately.
-- Legacy document_operations intentionally excluded.

CREATE TABLE invoices (
    id bigserial NOT NULL,
    filial_id bigint NOT NULL,
    store_id bigint NOT NULL,
    supplier_id bigint,
    customer_id bigint,
    currency_id bigint,
    tax_id character varying(100),
    invoice_number character varying(100),
    invoice_date timestamp without time zone NOT NULL,
    total_amount numeric(12,2) NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    document_type character varying(20) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    currency_rate numeric(12,2),
    type character varying(20),
    payment_status character varying(20),
    total_net numeric(14,2) DEFAULT 0,
    total_tax numeric(14,2) DEFAULT 0,
    net_amount numeric(14,2),
    ttn character varying(100),
    CONSTRAINT invoices_document_type_check CHECK (((document_type)::text = ANY (ARRAY[('income'::character varying)::text, ('expense'::character varying)::text, ('transfer'::character varying)::text, ('balance'::character varying)::text]))),
    CONSTRAINT invoices_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'posted'::character varying, 'cancelled'::character varying])::text[]))),
    CONSTRAINT invoices_pkey PRIMARY KEY (id)
);

CREATE TABLE invoice_items (
    id bigserial NOT NULL,
    invoice_id bigint NOT NULL,
    material_id bigint NOT NULL,
    qty numeric(12,2) NOT NULL,
    price numeric(12,2) NOT NULL,
    price_per_unit numeric(12,2) NOT NULL,
    total numeric(12,2) NOT NULL,
    pack_qty numeric(12,2) DEFAULT 1,
    fact_qty numeric(12,2) DEFAULT 0,
    unit_id bigint,
    pack_unit_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    expiry_date date,
    CONSTRAINT invoice_items_pkey PRIMARY KEY (id)
);

CREATE TABLE acts (
    id bigserial NOT NULL,
    filial_id bigint NOT NULL,
    act_number character varying(50) NOT NULL,
    act_date timestamp without time zone NOT NULL,
    patient_id bigint NOT NULL,
    doctor_id bigint,
    visit_id bigint,
    total_amount numeric(12,2) DEFAULT 0 NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    currency_id bigint,
    CONSTRAINT acts_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'posted'::character varying, 'cancelled'::character varying])::text[]))),
    CONSTRAINT acts_pkey PRIMARY KEY (id)
);

CREATE TABLE act_items (
    id bigserial NOT NULL,
    act_id bigint NOT NULL,
    service_id bigint NOT NULL,
    components jsonb,
    qty numeric(12,2) DEFAULT 1 NOT NULL,
    price numeric(12,2) NOT NULL,
    total numeric(12,2) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT act_items_price_check CHECK ((price >= (0)::numeric)),
    CONSTRAINT act_items_qty_check CHECK ((qty > (0)::numeric)),
    CONSTRAINT act_items_total_check CHECK ((total >= (0)::numeric)),
    CONSTRAINT act_items_pkey PRIMARY KEY (id)
);

CREATE TABLE visit_services (
    id bigserial NOT NULL,
    visit_id bigint NOT NULL,
    service_id bigint NOT NULL,
    qty numeric(12,2) DEFAULT 1,
    price numeric(12,2) NOT NULL,
    total numeric(12,2) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT visit_services_pkey PRIMARY KEY (id)
);

CREATE TABLE payments (
    id bigserial NOT NULL,
    filial_id bigint NOT NULL,
    patient_id bigint NOT NULL,
    act_id bigint,
    payment_date timestamp without time zone NOT NULL,
    amount numeric(12,2) NOT NULL,
    method character varying(50),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    payment_number character varying(50),
    CONSTRAINT payments_pkey PRIMARY KEY (id)
);

CREATE TABLE supplier_movements (
    id bigserial NOT NULL,
    supplier_id bigint NOT NULL,
    document_type character varying(50) NOT NULL,
    document_id bigint NOT NULL,
    total_sum numeric(14,2) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    tax_type smallint DEFAULT 1,
    currency_id bigint DEFAULT 1,
    net_sum numeric(14,2) DEFAULT 0,
    tax_sum numeric(14,2) DEFAULT 0,
    currency_rate numeric(14,2),
    currency_amount numeric(14,2),
    CONSTRAINT supplier_movements_pkey PRIMARY KEY (id)
);

CREATE TABLE money_in (
    id bigserial NOT NULL,
    document_number character varying(50),
    document_date date NOT NULL,
    account_id bigint NOT NULL,
    amount numeric(14,2) NOT NULL,
    currency_id bigint DEFAULT 1,
    comment text,
    created_at timestamp without time zone DEFAULT now(),
    updated_at timestamp without time zone DEFAULT now(),
    filial_id bigint,
    customer_id bigint,
    status character varying(50),
    CONSTRAINT money_in_pkey PRIMARY KEY (id)
);

CREATE TABLE money_out (
    id bigserial NOT NULL,
    document_number character varying(50),
    document_date date NOT NULL,
    account_id bigint NOT NULL,
    amount numeric(14,2) NOT NULL,
    currency_id bigint DEFAULT 1,
    comment text,
    created_at timestamp without time zone DEFAULT now(),
    updated_at timestamp without time zone DEFAULT now(),
    status character varying(50),
    customer_id bigint,
    filial_id bigint,
    payed_document character varying(50),
    payed_document_id bigint,
    CONSTRAINT money_out_pkey PRIMARY KEY (id)
);

CREATE TABLE money_movements (
    id bigserial NOT NULL,
    account_id bigint NOT NULL,
    document_type character varying(50),
    document_id bigint,
    direction smallint,
    amount numeric(14,2),
    created_at timestamp without time zone DEFAULT now(),
    CONSTRAINT money_movements_pkey PRIMARY KEY (id)
);

CREATE TABLE audit_logs (
    id bigserial NOT NULL,
    user_id bigint,
    entity_type character varying(255) NOT NULL,
    entity_id bigint,
    action character varying(255) NOT NULL,
    old_data json,
    new_data json,
    clinic_id bigint,
    filial_id bigint,
    ip_address character varying(255),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT audit_logs_pkey PRIMARY KEY (id)
);

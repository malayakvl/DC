-- 03_medical.sql
-- Tenant schema must be selected by the caller.
-- Foreign keys and additional indexes are installed separately.

CREATE TABLE cabinets (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    filial_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    place_count bigint,
    CONSTRAINT cabinets_pkey PRIMARY KEY (id)
);

CREATE TABLE patients (
    id bigserial NOT NULL,
    user_id bigint NOT NULL,
    medical_card_no character varying(50),
    registered_at date,
    patient_status_id bigint,
    discount double precision DEFAULT 0,
    balance numeric(12,2) DEFAULT 0,
    visits_count integer DEFAULT 0,
    last_visit date,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    phone character varying(50),
    address character varying(50),
    birthday date,
    notice text,
    payment text,
    contact text,
    status_id bigint,
    important_info text,
    gender character varying(50),
    curator_id bigint,
    CONSTRAINT patients_pkey PRIMARY KEY (id)
);

CREATE TABLE patient_access (
    id bigserial NOT NULL,
    patient_id bigint NOT NULL,
    service_name character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying,
    start_date date,
    end_date date,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT patient_access_status_check CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'expired'::character varying])::text[]))),
    CONSTRAINT patient_access_pkey PRIMARY KEY (id)
);

CREATE TABLE patient_documents (
    id bigserial NOT NULL,
    patient_id bigint NOT NULL,
    category character varying(32) NOT NULL,
    tooth character varying(50),
    note character varying(255),
    original_name character varying(255) NOT NULL,
    disk character varying(32) DEFAULT 'public'::character varying NOT NULL,
    file_path character varying(255) NOT NULL,
    mime_type character varying(120),
    size bigint DEFAULT 0 NOT NULL,
    uploaded_by bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT patient_documents_pkey PRIMARY KEY (id)
);

CREATE TABLE patient_filial_user (
    id bigserial NOT NULL,
    user_id bigint NOT NULL,
    filial_id bigint NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT patient_filial_user_pkey PRIMARY KEY (id)
);

CREATE TABLE patient_login_links (
    id bigserial NOT NULL,
    patient_id bigint NOT NULL,
    token character varying(255) NOT NULL,
    expires_at timestamp without time zone,
    used_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT patient_login_links_pkey PRIMARY KEY (id)
);

CREATE TABLE phones (
    id bigserial NOT NULL,
    patient_id bigint NOT NULL,
    phone character varying(20) NOT NULL,
    is_primary boolean DEFAULT false,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT phones_pkey PRIMARY KEY (id)
);

CREATE TABLE patient_treatments (
    id bigserial NOT NULL,
    patient_id bigint NOT NULL,
    filial_id bigint,
    treatment_date date NOT NULL,
    diagnosis character varying(255),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    stage_name character varying(255),
    type character varying(255),
    formula text,
    formula_type character varying(255),
    "perioValues" text,
    "chartsData" text,
    stage_id bigint,
    psr text,
    CONSTRAINT patient_treatment_pkey PRIMARY KEY (id)
);

CREATE TABLE treatment_details (
    id bigserial NOT NULL,
    treatment_id bigint NOT NULL,
    procedure character varying(255) NOT NULL,
    medications text,
    notes text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT treatment_details_pkey PRIMARY KEY (id)
);

CREATE TABLE treatment_plans (
    id bigserial NOT NULL,
    patient_id bigint NOT NULL,
    filial_id bigint,
    curator_id bigint,
    lead_doctor_id bigint,
    title character varying(255) NOT NULL,
    plan_variant character varying(50) DEFAULT 'optimal'::character varying,
    status character varying(50) DEFAULT 'draft'::character varying NOT NULL,
    estimated_duration character varying(100),
    notes text,
    source_formula_treatment_id bigint,
    created_by bigint,
    approved_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    attached_treatment_data_ids jsonb DEFAULT '[]'::jsonb NOT NULL,
    attached_document_ids jsonb DEFAULT '[]'::jsonb NOT NULL,
    CONSTRAINT treatment_plans_pkey PRIMARY KEY (id)
);

CREATE TABLE treatment_plan_stages (
    id bigserial NOT NULL,
    plan_id bigint NOT NULL,
    sort_order integer DEFAULT 1 NOT NULL,
    title character varying(255) NOT NULL,
    description text,
    status character varying(50) DEFAULT 'draft'::character varying NOT NULL,
    planned_date date,
    linked_treatment_stage_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT treatment_plan_stages_pkey PRIMARY KEY (id)
);

CREATE TABLE treatment_plan_items (
    id bigserial NOT NULL,
    stage_id bigint NOT NULL,
    sort_order integer DEFAULT 1 NOT NULL,
    target_type character varying(30) DEFAULT 'tooth'::character varying NOT NULL,
    tooth_code character varying(10),
    diagnosis_code character varying(50),
    diagnosis_label character varying(255),
    service_id bigint,
    service_name character varying(255) NOT NULL,
    doctor_id bigint,
    quantity integer DEFAULT 1 NOT NULL,
    unit_label character varying(30) DEFAULT 'посл.'::character varying,
    unit_price numeric(12,2) DEFAULT 0 NOT NULL,
    discount_percent numeric(5,2) DEFAULT 0 NOT NULL,
    total_price numeric(12,2) DEFAULT 0 NOT NULL,
    is_completed boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT treatment_plan_items_pkey PRIMARY KEY (id)
);

CREATE TABLE schedulers (
    id bigserial NOT NULL,
    title character varying(255),
    clinic_id bigint,
    doctor_id bigint,
    patient_id bigint,
    cabinet_id bigint,
    event_date date,
    event_time_from time without time zone,
    event_time_to time without time zone,
    description text,
    status_color character varying(255),
    status_name character varying(255),
    services text,
    priority boolean,
    assistent_id integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    total_price numeric(10,2),
    filial_id bigint,
    plan_id bigint,
    stage_id bigint,
    CONSTRAINT schedulers_pkey PRIMARY KEY (id)
);

-- Tenant core tables. Execute with tenant search_path inside a transaction.
-- Foreign keys are installed separately.

CREATE TABLE clinic_filials (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    address text,
    uraddress text,
    inn character varying(20),
    edrpou character varying(20),
    phone character varying(20),
    clinic_id bigint NOT NULL,
    store_id bigint,
    ceo_id bigint,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    start_at time without time zone,
    end_at time without time zone,
    CONSTRAINT clinic_filials_pkey PRIMARY KEY (id)
);

CREATE TABLE roles (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT roles_pkey PRIMARY KEY (id)
);

CREATE TABLE permissions (
    id bigserial NOT NULL,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT permissions_pkey PRIMARY KEY (id)
);

CREATE TABLE clinic_filial_user (
    id bigserial NOT NULL,
    clinic_id bigint NOT NULL,
    filial_id bigint NOT NULL,
    user_id bigint NOT NULL,
    color character varying(7) DEFAULT NULL::character varying,
    phone character varying(20) DEFAULT NULL::character varying,
    avatar character varying(255) DEFAULT NULL::character varying,
    invite_token character varying(255) DEFAULT NULL::character varying,
    role_id bigint NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    inn character varying(20),
    in_scheduler boolean,
    CONSTRAINT clinic_filial_user_pkey PRIMARY KEY (id)
);

CREATE TABLE role_has_permissions (
    permission_id bigint NOT NULL,
    role_id bigint NOT NULL,
    CONSTRAINT role_has_permissions_pkey PRIMARY KEY (permission_id, role_id)
);

CREATE TABLE model_has_roles (
    role_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL,
    CONSTRAINT model_has_roles_pkey PRIMARY KEY (role_id, model_id, model_type)
);

CREATE TABLE model_has_permissions (
    permission_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL,
    CONSTRAINT model_has_permissions_pkey PRIMARY KEY (permission_id, model_id, model_type)
);

CREATE UNIQUE INDEX clinic_filial_user_unique
    ON clinic_filial_user (clinic_id, filial_id, user_id);

-- 06_salary.sql
-- Execute with search_path set to the new clinic schema.
-- Foreign keys and additional unique constraints are applied in 08_constraints.sql.


CREATE TABLE salary_settings (
    id BIGSERIAL PRIMARY KEY,
    filial_id bigint NOT NULL,
    shift_minutes integer DEFAULT 240 NOT NULL,
    deduct_material_cost boolean DEFAULT false NOT NULL,
    admin_time_source character varying(20) DEFAULT 'clinic_hours'::character varying NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT salary_settings_admin_time_source_check CHECK (((admin_time_source)::text = ANY ((ARRAY['clinic_hours'::character varying, 'appointments'::character varying])::text[]))),
    CONSTRAINT salary_settings_shift_minutes_check CHECK (((shift_minutes > 0) AND (shift_minutes <= 1440)))
);

CREATE TABLE salary_contracts (
    id BIGSERIAL PRIMARY KEY,
    fixed_salary numeric(12,2),
    fixed_salary_period character varying(20),
    hourly_rate numeric(12,2),
    overtime_rate numeric(12,2),
    shift_minutes integer,
    service_percent_enabled boolean DEFAULT false NOT NULL,
    deduct_material_cost boolean,
    valid_from date DEFAULT CURRENT_DATE NOT NULL,
    valid_to date,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    user_id bigint NOT NULL,
    filial_id bigint NOT NULL,
    CONSTRAINT salary_contracts_check CHECK (((valid_to IS NULL) OR (valid_to >= valid_from))),
    CONSTRAINT salary_contracts_check1 CHECK ((((fixed_salary IS NULL) AND (fixed_salary_period IS NULL)) OR ((fixed_salary IS NOT NULL) AND (fixed_salary_period IS NOT NULL)))),
    CONSTRAINT salary_contracts_fixed_salary_check CHECK ((fixed_salary >= (0)::numeric)),
    CONSTRAINT salary_contracts_fixed_salary_period_check CHECK (((fixed_salary_period)::text = ANY ((ARRAY['month'::character varying, 'shift'::character varying])::text[]))),
    CONSTRAINT salary_contracts_hourly_rate_check CHECK ((hourly_rate >= (0)::numeric)),
    CONSTRAINT salary_contracts_overtime_rate_check CHECK ((overtime_rate >= (0)::numeric)),
    CONSTRAINT salary_contracts_shift_minutes_check CHECK (((shift_minutes > 0) AND (shift_minutes <= 1440)))
);

CREATE TABLE salary_service_rates (
    id BIGSERIAL PRIMARY KEY,
    salary_contract_id bigint NOT NULL,
    pricing_id bigint NOT NULL,
    doctor_percent numeric(5,2),
    assistant_percent numeric(5,2),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT salary_service_rates_assistant_percent_check CHECK (((assistant_percent >= (0)::numeric) AND (assistant_percent <= (100)::numeric))),
    CONSTRAINT salary_service_rates_doctor_percent_check CHECK (((doctor_percent >= (0)::numeric) AND (doctor_percent <= (100)::numeric)))
);
-- Legacy employee salary settings.
-- Retained until migration to salary contracts is completed.

CREATE TABLE employee_salary_settings (
                                          id bigserial NOT NULL,
                                          user_id bigint NOT NULL,
                                          base_salary numeric(12,2) DEFAULT 0.00,
                                          salary_type character varying(20) DEFAULT 'hybrid',
                                          created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                          updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,

                                          CONSTRAINT employee_salary_settings_pkey
                                              PRIMARY KEY (id)
);


CREATE TABLE employee_category_commissions (
                                               id bigserial NOT NULL,
                                               employee_salary_setting_id bigint NOT NULL,
                                               category_id bigint NOT NULL,
                                               percentage numeric(5,2) DEFAULT 0.00,
                                               created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                               updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,

                                               CONSTRAINT employee_category_commissions_pkey
                                                   PRIMARY KEY (id)
);


-- Legacy tenant employee education records.
-- Retained pending HR module audit.

CREATE TABLE employee_educations (
                                     id bigserial NOT NULL,
                                     user_id bigint NOT NULL,
                                     institution character varying(255) NOT NULL,
                                     education_level character varying(255) DEFAULT NULL,
                                     speciality character varying(255) DEFAULT NULL,
                                     qualification character varying(255) DEFAULT NULL,
                                     start_year smallint,
                                     graduation_year smallint,
                                     diploma_number character varying(255) DEFAULT NULL,
                                     issued_at date,
                                     notes text,
                                     created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                                     updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,

                                     CONSTRAINT employee_educations_pkey
                                         PRIMARY KEY (id)
);
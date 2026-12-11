<?php

namespace App\Services;

use App\Constants\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

class ClinicSchemaService
{
    protected array $defaultPermissions = Permissions::DEFAULT_PERMISSIONS;

    /**
     * Create a new schema for the clinic and initialize all required tables
     *
     * @param int $clinicId
     * @return void
     */
    public function createClinicSchema(int $clinicId): void
    {
        $schemaName = 'clinic_' . $clinicId;
        
        // Create the new schema
        DB::statement("CREATE SCHEMA IF NOT EXISTS {$schemaName}");
        
        // Set search path to the new schema
        $originalSearchPath = DB::select("SHOW search_path")[0]->search_path;
        DB::statement("SET search_path TO {$schemaName}");
        
        try {
            // Create required tables in the new schema
            $this->createClinicTables();

            // Create default catalogs (materials, producers, etc.)
            $this->createDefaultCatalogs();

            // Seed default material categories
            $this->seedDefaultMaterialCategories();

            // Create default catalogs (materials, producers, etc.)
            $this->seedDefaultServices();

            // Seed default units
            $this->seedDefaultUnits();

            // Seed default taxes
            $this->seedDefaultTaxes();

            // Create default documents
            $this->createDefaultDocuments();

            // Create payroll tables
            $this->createSalaryTables();

            // Create default roles
            $this->createDefaultRoles();
            
            // Create default permissions
            $this->createDefaultPermissions();
            
            // Create default currencies and exchange rates
            $this->createDefaultCurrencies($clinicId);

            // Create default store
            $this->createDefaultStore($clinicId);

            // Create default patient discount statuses
//            $this->createDefaultPatientDiscountStatuses($clinicId);

            // Create default visit schedule statuses
            $this->createDefaultVisitScheduleStatuses($clinicId);

            $this->createChatTables();

            // Seed default payment methods
            $this->seedDefaultPaymentMethods();
        } finally {
            // Restore original search path
            DB::statement("SET search_path TO {$originalSearchPath}");
        }
    }
    
    /**
     * Create all required tables for a new clinic schema
     *
     * @return void
     */
    protected function createClinicTables(): void
    {
        // Create clinic_filials table
        DB::statement("
            CREATE TABLE IF NOT EXISTS clinic_filials (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                address TEXT,
                uraddress TEXT,
                inn VARCHAR(20),
                edrpou VARCHAR(20),
                phone VARCHAR(20),
                clinic_id BIGINT NOT NULL,
                store_id BIGINT,
                ceo_id BIGINT,
                start_at TIME,
                end_at TIME,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Create users table (simplified version for clinic schema)
        // Spatie permissions require the users table to be in the same schema as the permission tables
        // DB::statement("
        //     CREATE TABLE IF NOT EXISTS users (
        //         id BIGSERIAL PRIMARY KEY,
        //         name VARCHAR(255) NOT NULL,
        //         email VARCHAR(255) UNIQUE NOT NULL,
        //         email_verified_at TIMESTAMP NULL,
        //         password VARCHAR(255) NOT NULL,
        //         remember_token VARCHAR(100) NULL,
        //         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        //         updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        //     )
        // ");
        
        // Create roles table for Spatie permissions
        DB::statement("
            CREATE TABLE IF NOT EXISTS roles (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                guard_name VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Create permissions table for Spatie permissions
        DB::statement("
            CREATE TABLE IF NOT EXISTS permissions (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                guard_name VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Create role_has_permissions table for Spatie permissions
        DB::statement("
            CREATE TABLE IF NOT EXISTS role_has_permissions (
                permission_id BIGINT NOT NULL,
                role_id BIGINT NOT NULL,
                PRIMARY KEY (permission_id, role_id)
            )
        ");
        
        // Create model_has_roles table for Spatie permissions
        DB::statement("
            CREATE TABLE IF NOT EXISTS model_has_roles (
                role_id BIGINT NOT NULL,
                model_type VARCHAR(255) NOT NULL,
                model_id BIGINT NOT NULL,
                PRIMARY KEY (role_id, model_id, model_type)
            )
        ");
        
        // Create model_has_permissions table for Spatie permissions
        DB::statement("
            CREATE TABLE IF NOT EXISTS model_has_permissions (
                permission_id BIGINT NOT NULL,
                model_type VARCHAR(255) NOT NULL,
                model_id BIGINT NOT NULL,
                PRIMARY KEY (permission_id, model_id, model_type)
            )
        ");

//        DB::statement("
//            CREATE TABLE IF NOT EXISTS employee_educations (
//                id BIGSERIAL PRIMARY KEY,
//                user_id BIGINT NOT NULL,
//
//                institution VARCHAR(255) NOT NULL,
//                education_level VARCHAR(255) DEFAULT NULL,
//                speciality VARCHAR(255) DEFAULT NULL,
//                qualification VARCHAR(255) DEFAULT NULL,
//
//                start_year SMALLINT DEFAULT NULL,
//                graduation_year SMALLINT DEFAULT NULL,
//
//                diploma_number VARCHAR(255) DEFAULT NULL,
//                issued_at DATE DEFAULT NULL,
//
//                notes TEXT DEFAULT NULL,
//
//                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
//                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
//
//                FOREIGN KEY (user_id)
//                    REFERENCES core.users(id)
//                    ON DELETE RESTRICT
//            )
//        ");
//
//        DB::statement("
//            CREATE INDEX IF NOT EXISTS idx_employee_educations_user_id
//            ON employee_educations (user_id)
//        ");
//
//        DB::statement("
//            CREATE TABLE IF NOT EXISTS employee_education_documents (
//                id BIGSERIAL PRIMARY KEY,
//                education_id BIGINT NOT NULL,
//
//                name VARCHAR(255) NOT NULL,
//                original_name VARCHAR(255) NOT NULL,
//                file_path TEXT NOT NULL,
//                mime_type VARCHAR(100) DEFAULT NULL,
//                file_size BIGINT DEFAULT NULL,
//
//                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
//                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
//
//                FOREIGN KEY (education_id)
//                    REFERENCES employee_educations(id)
//                    ON DELETE CASCADE
//            )
//        ");
//
//        DB::statement("
//            CREATE INDEX IF NOT EXISTS idx_education_documents_education_id
//            ON employee_education_documents (education_id)
//        ");
        
        // Create currencies table
        DB::statement("
            CREATE TABLE IF NOT EXISTS currencies (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(10) NOT NULL,
                symbol VARCHAR(3) DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Create currency_exchanges table
        DB::statement("
            CREATE TABLE IF NOT EXISTS currency_exchanges (
                id BIGSERIAL PRIMARY KEY,
                clinic_id BIGINT NOT NULL,
                currency_id BIGINT NOT NULL,
                rate_value DECIMAL(10, 4) NOT NULL,
                rate_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Create additional clinic-specific tables as needed
        // This is a simplified version - you may need to add more tables based on your requirements

        
        DB::statement("
            CREATE TABLE IF NOT EXISTS services (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                price DECIMAL(10, 2) DEFAULT 0.00,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        // Create clinic_filial_user table
        DB::statement("
            CREATE TABLE IF NOT EXISTS clinic_filial_user (
                id BIGSERIAL PRIMARY KEY,
                clinic_id BIGINT NOT NULL,
                filial_id BIGINT NOT NULL,
                user_id BIGINT NOT NULL,
                color VARCHAR(7) DEFAULT NULL,
                phone VARCHAR(20) DEFAULT NULL,
                inn VARCHAR(20) DEFAULT NULL,
                avatar VARCHAR(255) DEFAULT NULL,
                invite_token VARCHAR(255) DEFAULT NULL,
                role_id BIGINT NOT NULL,
                in_scheduler boolean DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        DB::statement("CREATE UNIQUE INDEX clinic_filial_user_unique
            ON clinic_filial_user (clinic_id, filial_id, user_id);
        ");

        // Create stores table
        DB::statement("
            CREATE TABLE IF NOT EXISTS stores (
                id BIGSERIAL PRIMARY KEY,
                is_main BOOLEAN   default false,
                name VARCHAR(255) NOT NULL,
                address TEXT,
                uraddress TEXT,
                phone VARCHAR(20),
                user_id BIGINT,
                filial_id BIGINT,
                clinic_id BIGINT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create price_categories table
        DB::statement("
            CREATE TABLE IF NOT EXISTS price_categories (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // DB::statement("
        //     CREATE TABLE IF NOT EXISTS price_categories (
        //         id BIGSERIAL PRIMARY KEY,
        //         name VARCHAR(255) NOT NULL,
        //         created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        //         updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        //     )
        // ");

        // Create pricings table
        DB::statement("
            CREATE TABLE IF NOT EXISTS pricings (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                price DECIMAL(10, 2),
                total_price DECIMAL(10, 2),
                category_id BIGINT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement(
            "CREATE TABLE IF NOT EXISTS pricing_items (
                id BIGSERIAL PRIMARY KEY,
                pricing_id BIGINT NOT NULL,
                material_id BIGINT,
                quantity DECIMAL(10, 2),
                unit_id BIGINT,
                price DECIMAL(10, 2),
                total DECIMAL(10, 2),
                mark_up DOUBLE PRECISION DEFAULT 0,
                base_price DECIMAL(10, 2),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        

        // Create schedulers table
        DB::statement("
            CREATE TABLE IF NOT EXISTS schedulers (
                id BIGSERIAL PRIMARY KEY,
                title VARCHAR(255),
                clinic_id BIGINT,
                filial_id BIGINT,
                doctor_id BIGINT,
                patient_id BIGINT,
                cabinet_id BIGINT,
                event_date DATE,
                event_time_from TIME,
                event_time_to TIME,
                description TEXT,
                status_color VARCHAR(255),
                status_name VARCHAR(255),
                services TEXT,
                priority BOOLEAN,
                assistent_id INTEGER,
                total_price DECIMAL(10, 2),
                plan_id INTEGER,
                stage_id INTEGER,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create patient_statuses table
        DB::statement("
            CREATE TABLE IF NOT EXISTS patient_discount_statuses (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                discount DOUBLE PRECISION NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create visit_schedule_statuses table
        DB::statement("
            CREATE TABLE IF NOT EXISTS visit_schedule_statuses (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                color VARCHAR(255) NOT NULL DEFAULT '#000000',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create size table
        DB::statement("
            CREATE TABLE IF NOT EXISTS sizes(
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                clinic_id BIGINT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create unit table
        DB::statement("
            CREATE TABLE IF NOT EXISTS units (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                unit_qty INTEGER,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create taxes table
        DB::statement("
            CREATE TABLE IF NOT EXISTS taxes (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                rate DOUBLE PRECISION NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS patient_filial_user (
                id BIGSERIAL PRIMARY KEY,
                user_id BIGINT NOT NULL REFERENCES core.users(id), -- пациент
                filial_id BIGINT NOT NULL REFERENCES clinic_filials(id),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(user_id, filial_id)
            )
        ");

        // Create store_materials table
        DB::statement("
            CREATE TABLE IF NOT EXISTS store_materials (
                id BIGSERIAL PRIMARY KEY,
                doc_date TIMESTAMP,
                document_type VARCHAR(255),
                document_id BIGINT,
                store_id BIGINT,
                material_id BIGINT,
                producer_id BIGINT,
                qty DOUBLE PRECISION,
                store_qty DOUBLE PRECISION,
                unit_id BIGINT,
                fact_qty DOUBLE PRECISION,
                store_fact_qty DOUBLE PRECISION,
                fact_unit_id BIGINT,
                price_per_unit DOUBLE PRECISION,
                pack_qty DOUBLE PRECISION,
                pack_unit_id BIGINT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create patient_access table
        DB::statement("
            CREATE TABLE IF NOT EXISTS patient_access (
                id BIGSERIAL PRIMARY KEY,
                patient_id BIGINT NOT NULL,
                service_name VARCHAR(255) NOT NULL,
                status VARCHAR(255) DEFAULT 'active' CHECK (status IN ('active', 'expired')),
                start_date DATE NULL,
                end_date DATE NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS phones (
                id BIGSERIAL PRIMARY KEY,
                patient_id BIGINT NOT NULL,
                phone VARCHAR(20) NOT NULL,
                is_primary BOOLEAN DEFAULT FALSE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_patient
                    FOREIGN KEY(patient_id) 
                    REFERENCES patients(id)
                    ON DELETE CASCADE
            )
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS treatment_plans (
                id bigserial PRIMARY KEY,
                patient_id bigint NOT NULL, -- або user_id (як у вас називається ID пацієнта)
                filial_id bigint,
                curator_id bigint, -- куратор плану лікування (лікар/менеджер)
                lead_doctor_id bigint, -- провідний лікар/хірург
                title character varying(255) NOT NULL, -- напр. План А: Комплексна реабілітація
                plan_variant character varying(50) DEFAULT 'optimal', -- 'optimal' | 'alternative' | 'custom'
                status character varying(50) NOT NULL DEFAULT 'draft', -- 'draft' | 'pending_approval' | 'approved' | 'in_progress' | 'completed' | 'archived'
                estimated_duration character varying(100), -- напр. 3-4 місяці
                notes text,
                source_formula_treatment_id bigint REFERENCES patient_treatments(id) ON DELETE SET NULL, -- з якої формули підтягували патології
                attached_treatment_data_ids JSONB NOT NULL DEFAULT '[]'::jsonb,
                attached_document_ids JSONB NOT NULL DEFAULT '[]'::jsonb,
                created_by bigint,
                approved_at timestamp without time zone,
                created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
            );
        ");

        DB::statement("CREATE UNIQUE INDEX patient_treatment_pkey ON patient_treatments(id int8_ops);");

        DB::statement("
            CREATE TABLE IF NOT EXISTS treatment_plans (CREATE TABLE treatment_plan_stages (
                id bigserial PRIMARY KEY,
                plan_id bigint NOT NULL REFERENCES clinic_1.treatment_plans(id) ON DELETE CASCADE,
                sort_order integer NOT NULL DEFAULT 1,
                title character varying(255) NOT NULL, -- напр. Невідкладна допомога та терапевтична санація
                description text, -- напр. Термін виконання: 1-2 візити
                status character varying(50) NOT NULL DEFAULT 'draft', -- 'draft' | 'formed' | 'approved' | 'in_progress' | 'completed'
                planned_date date,
                linked_treatment_stage_id bigint REFERENCES patient_treatments(id) ON DELETE SET NULL, -- зв'язок з реальним етапом лікування
                created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
            );)
        ");

        DB::statement("CREATE INDEX idx_treatment_plan_stages_plan ON treatment_plan_stages(plan_id);");

        DB::statement("
            CREATE TABLE treatment_plan_items (
                id bigserial PRIMARY KEY,
                stage_id bigint NOT NULL REFERENCES clinic_1.treatment_plan_stages(id) ON DELETE CASCADE,
                sort_order integer NOT NULL DEFAULT 1,
                target_type character varying(30) NOT NULL DEFAULT 'tooth', -- 'tooth' | 'upper_jaw' | 'lower_jaw' | 'both_jaws' | 'general'
                tooth_code character varying(10), -- напр. '18', '45', '48' (NULL якщо щелепа/загальне)
                diagnosis_code character varying(50), -- напр. 'K02.0' або ключ стану з формули, щоб підсвічувати ✓ В Етапі 2
                diagnosis_label character varying(255), -- напр. Фісурна пігментація
                service_id bigint, -- ID послуги з прайсу клініки (NULL якщо введено вручну)
                service_name character varying(255) NOT NULL, -- назва маніпуляції (снапшот назви)
                doctor_id bigint, -- виконавець цієї маніпуляції
                quantity integer NOT NULL DEFAULT 1,
                unit_label character varying(30) DEFAULT 'посл.', -- 'посл.' | 'сеанс' | 'шт'
                unit_price numeric(12, 2) NOT NULL DEFAULT 0,
                discount_percent numeric(5, 2) NOT NULL DEFAULT 0,
                total_price numeric(12, 2) NOT NULL DEFAULT 0, -- (quantity * unit_price) з урахуванням знижки
                is_completed boolean NOT NULL DEFAULT false, -- чи вже виконано/закрито актом
                created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
            );
        ");

        DB::statement("CREATE INDEX idx_treatment_plan_items_stage ON treatment_plan_items(stage_id);");

        // Create patient_treatment table
        DB::statement("
            CREATE TABLE IF NOT EXISTS patient_treatments (
                id BIGSERIAL PRIMARY KEY,
                patient_id BIGINT NOT NULL,
                stage_name VARCHAR(255) NOT NULL,
                type VARCHAR(255) NOT NULL,
                filial_id BIGINT,
                treatment_date DATE NOT NULL,
                diagnosis VARCHAR(255),
                formula TEXT,
                psr TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create treatment_details table
        DB::statement("
            CREATE TABLE IF NOT EXISTS treatment_details (
                id BIGSERIAL PRIMARY KEY,
                treatment_id BIGINT NOT NULL,
                procedure VARCHAR(255) NOT NULL,
                medications TEXT,
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS patient_documents (
                id BIGSERIAL PRIMARY KEY,
                patient_id BIGINT NOT NULL,
                category VARCHAR(32) NOT NULL,
                tooth VARCHAR(50) NULL,
                note VARCHAR(255) NULL,
                original_name VARCHAR(255) NOT NULL,
                disk VARCHAR(32) NOT NULL DEFAULT 'public',
                file_path VARCHAR(255) NOT NULL,
                mime_type VARCHAR(120) NULL,
                size BIGINT NOT NULL DEFAULT 0,
                uploaded_by BIGINT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS patient_documents_patient_id_idx
                ON patient_documents (patient_id);
            
                CREATE INDEX IF NOT EXISTS patient_documents_category_idx
                ON patient_documents (category);
        ");

        // Create audit_logs table
        DB::statement("
            CREATE TABLE IF NOT EXISTS audit_logs (
                id BIGSERIAL PRIMARY KEY,
                user_id BIGINT,
                entity_type VARCHAR(255) NOT NULL,
                entity_id BIGINT,
                action VARCHAR(255) NOT NULL,
                old_data JSON,
                new_data JSON,
                clinic_id BIGINT,
                filial_id BIGINT,
                ip_address VARCHAR(255),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Create indexes for audit_logs
        DB::statement("CREATE INDEX IF NOT EXISTS audit_logs_user_id_created_at_idx ON audit_logs (user_id, created_at)");
        DB::statement("CREATE INDEX IF NOT EXISTS audit_logs_clinic_id_created_at_idx ON audit_logs (clinic_id, created_at)");
        DB::statement("CREATE INDEX IF NOT EXISTS audit_logs_entity_type_entity_id_idx ON audit_logs (entity_type, entity_id)");
        DB::statement("CREATE INDEX IF NOT EXISTS audit_logs_created_at_idx ON audit_logs (created_at)");
    }

    protected function createDefaultCatalogs(): void
    {
        // Material categories
        DB::statement("
            CREATE TABLE IF NOT EXISTS material_categories (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                special BOOLEAN,
                percent DOUBLE PRECISION DEFAULT 0,
                parent_id BIGINT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Producers
        DB::statement("
            CREATE TABLE IF NOT EXISTS producers (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                percent DOUBLE PRECISION DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Suppliers
        DB::statement("
            CREATE TABLE IF NOT EXISTS suppliers (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                contact_name VARCHAR(255),
                email VARCHAR(255),
                phone VARCHAR(50),
                edrpou VARCHAR(50),
                bank_number VARCHAR(50),
                address TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Materials
        DB::statement("
            CREATE TABLE IF NOT EXISTS materials (
                id BIGSERIAL PRIMARY KEY,

                -- Основное
                name VARCHAR(255) NOT NULL,
                category_id BIGINT NOT NULL,
                producer_id BIGINT NOT NULL,

                -- Единицы
                unit_id BIGINT NOT NULL,           -- шт / тюбик / флакон
                weight NUMERIC(10,3),               -- 2.2
                weightunit_id BIGINT,               -- г / мл

                -- Цены (ДОВІДНИК, не склад)
                price NUMERIC(12,2) DEFAULT 0,       -- закупочная
                retail_price NUMERIC(12,2) DEFAULT 0,
                percent NUMERIC(6,2) DEFAULT 0,
                price_per_unit NUMERIC(12,4) DEFAULT 0,
                expected_uses INTEGER DEFAULT NULL,
                is_instrument BOOLEAN NOT NULL DEFAULT FALSE,

                articul VARCHAR(255) DEFAULT 0,
                image VARCHAR(255) DEFAULT 0,

                -- Служебное
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");


        // Service categories
        DB::statement("
            CREATE TABLE IF NOT EXISTS service_categories (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                special BOOLEAN,
                parent_id BIGINT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Services
        DB::statement("
            CREATE TABLE IF NOT EXISTS services (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                category_id BIGINT,
                price NUMERIC(12,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS service_components (
                id BIGSERIAL PRIMARY KEY,
//                service_id BIGINT NOT NULL REFERENCES services(id) ON DELETE CASCADE,
                component_type VARCHAR(50) NOT NULL,   -- 'material' или 'work'
                component_id BIGINT,                   -- material_id или null для работы врача
                qty NUMERIC(12,2) DEFAULT 1,          -- количество материала/работы
                price NUMERIC(12,2) DEFAULT 0,        -- цена материала/работы
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Cabinets
        DB::statement("
            CREATE TABLE IF NOT EXISTS cabinets (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                filial_id BIGINT,
                place_count BIGINT DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Payment methods
        DB::statement("
            CREATE TABLE IF NOT EXISTS payment_methods (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                bank_account VARCHAR(255),
                currency_id BIGINT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement("
            CREATE TABLE patients (
                id BIGSERIAL PRIMARY KEY,
                user_id BIGINT NOT NULL,
                medical_card_no VARCHAR(50),
                registered_at DATE,
                patient_status_id BIGINT,
                discount DOUBLE PRECISION DEFAULT 0,
                balance NUMERIC(12,2) DEFAULT 0,
                visits_count INT DEFAULT 0,
                last_visit DATE,
                address VARCHAR(255),
                birthday DATE,
                notice TEXT,    
                phone VARCHAR(50),
                payment VARCHAR(255),
                contact VARCHAR(50),
                status_id BIGINT,
                important_info TEXT,
                gender VARCHAR(50),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ");

        DB::statement("
            CREATE TABLE patient_login_links (
                id BIGSERIAL PRIMARY KEY,
                patient_id BIGINT NOT NULL,
                token VARCHAR(255) NOT NULL,
                expires_at TIMESTAMP WITHOUT TIME ZONE,
                used_at TIMESTAMP WITHOUT TIME ZONE,
                created_at TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT patient_login_links_patient_fk
                    FOREIGN KEY (patient_id)
                    REFERENCES patients(id)
                    ON DELETE CASCADE
            );
        ");

        DB::statement("CREATE UNIQUE INDEX patient_login_links_token_uq ON patient_login_links (token);");

    }

    /**
     * Create Chatify v2 tables inside the clinic schema.
     */
    protected function createChatTables(): void
    {
        // 1. Conversations
        DB::statement("
            CREATE TABLE IF NOT EXISTS ch_conversations (
                id UUID PRIMARY KEY,
                type VARCHAR(20) NOT NULL DEFAULT 'direct',
                name VARCHAR(255),
                description TEXT,
                avatar VARCHAR(255),
                created_by BIGINT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_ch_conversations_user FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE CASCADE
            )
        ");
        DB::statement("CREATE INDEX IF NOT EXISTS ch_conversations_type_created_at_idx ON ch_conversations (type, created_at)");

        // 2. Participants
        DB::statement("
            CREATE TABLE IF NOT EXISTS ch_conversation_participants (
                id UUID PRIMARY KEY,
                conversation_id UUID NOT NULL,
                user_id BIGINT NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'member',
                permissions JSONB,
                last_read_at TIMESTAMP,
                is_pinned BOOLEAN NOT NULL DEFAULT FALSE,
                pin_order INT,
                hidden_at TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT ch_conversation_participants_unique UNIQUE (conversation_id, user_id),
                CONSTRAINT fk_ch_participants_conv FOREIGN KEY (conversation_id) REFERENCES ch_conversations(id) ON DELETE CASCADE,
                CONSTRAINT fk_ch_participants_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE
            )
        ");
        DB::statement("CREATE INDEX IF NOT EXISTS ch_participants_user_conv_idx ON ch_conversation_participants (user_id, conversation_id)");

        // 3. Messages
        DB::statement("
            CREATE TABLE IF NOT EXISTS ch_messages (
                id UUID PRIMARY KEY,
                conversation_id UUID NOT NULL,
                user_id BIGINT NOT NULL,
                kind VARCHAR(20) NOT NULL DEFAULT 'user',
                body TEXT,
                attachment JSONB,
                system_event JSONB,
                edited_at TIMESTAMP,
                reply_to_message_id UUID,
                forwarded_from_message_id UUID,
                deleted_at TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_ch_messages_conv FOREIGN KEY (conversation_id) REFERENCES ch_conversations(id) ON DELETE CASCADE,
                CONSTRAINT fk_ch_messages_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE,
                CONSTRAINT fk_ch_messages_reply FOREIGN KEY (reply_to_message_id) REFERENCES ch_messages(id) ON DELETE SET NULL,
                CONSTRAINT fk_ch_messages_forward FOREIGN KEY (forwarded_from_message_id) REFERENCES ch_messages(id) ON DELETE SET NULL
            )
        ");
        DB::statement("CREATE INDEX IF NOT EXISTS ch_messages_conv_created_at_idx ON ch_messages (conversation_id, created_at)");

        // 4. User Settings
        DB::statement("
            CREATE TABLE IF NOT EXISTS ch_user_settings (
                user_id BIGINT PRIMARY KEY,
                avatar VARCHAR(255) NOT NULL DEFAULT 'avatar.png',
                dark_mode BOOLEAN NOT NULL DEFAULT FALSE,
                messenger_color VARCHAR(255),
                theme_preferences JSONB,
                chat_background VARCHAR(255),
                active_status BOOLEAN NOT NULL DEFAULT TRUE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_ch_user_settings_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE
            )
        ");

        // 5. Favorites
        DB::statement("
            CREATE TABLE IF NOT EXISTS ch_favorites (
                id UUID PRIMARY KEY,
                user_id BIGINT NOT NULL,
                favorite_user_id BIGINT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT ch_favorites_unique UNIQUE (user_id, favorite_user_id),
                CONSTRAINT fk_ch_favorites_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE,
                CONSTRAINT fk_ch_favorites_fav_user FOREIGN KEY (favorite_user_id) REFERENCES public.users(id) ON DELETE CASCADE
            )
        ");

        // 6. Message User States
        DB::statement("
            CREATE TABLE IF NOT EXISTS ch_message_user_states (
                id UUID PRIMARY KEY,
                message_id UUID NOT NULL,
                user_id BIGINT NOT NULL,
                hidden_at TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT ch_msg_user_states_unique UNIQUE (message_id, user_id),
                CONSTRAINT fk_ch_msg_states_msg FOREIGN KEY (message_id) REFERENCES ch_messages(id) ON DELETE CASCADE,
                CONSTRAINT fk_ch_msg_states_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE
            )
        ");

        // 7. Blocks
        DB::statement("
            CREATE TABLE IF NOT EXISTS ch_user_blocks (
                id UUID PRIMARY KEY,
                blocker_id BIGINT NOT NULL,
                blocked_user_id BIGINT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT ch_user_blocks_unique UNIQUE (blocker_id, blocked_user_id)
            )
        ");
        DB::statement("CREATE INDEX IF NOT EXISTS ch_user_blocks_blocked_idx ON ch_user_blocks (blocked_user_id)");
    }

    /**
     * Seed default material categories
     *
     * @return void
     */
    protected function seedDefaultMaterialCategories(): void
    {
        $materialCategories = [
            [
                'name' => 'Пломбувальні матеріали',
                'special' => false,
                'percent' => 10,
                'parent_id' => null,
                'children' => [
                    [
                        'name' => 'Реставраційні пломбувальні матеріали',
                        'special' => false,
                        'percent' => 20,
                        'parent_id' => null,
                    ],
                    [
                        'name' => 'Адгезивні системи та травильні гелі',
                        'special' => false,
                        'percent' => 15,
                        'parent_id' => null,
                    ],
                    [
                        'name' => 'Цементи для Фіксації',
                        'special' => false,
                        'percent' => 15,
                        'parent_id' => null,
                    ],
                ],
            ],
            [
                'name' => 'Ортопедія',
                'special' => false,
                'percent' => 25,
                'parent_id' => null,
            ],
            [
                'name' => 'Хірургія',
                'special' => false,
                'percent' => 30,
                'parent_id' => null,
            ],
            [
                'name' => 'Анестезія',
                'special' => false,
                'percent' => 0,
                'parent_id' => null,
            ],
        ];

        // Check if we already have material categories to avoid duplicates
        $existingCategories = DB::table('material_categories')->count();
        
        if ($existingCategories > 0) {
            // Categories already exist, don't insert duplicates
            return;
        }

        foreach ($materialCategories as $category) {
            // Extract children if they exist
            $children = $category['children'] ?? [];
            unset($category['children']);
            
            // Add timestamps
            $category['created_at'] = now();
            $category['updated_at'] = now();
            
            // Insert the parent category
            $parentId = DB::table('material_categories')->insertGetId($category);
            
            // Insert children if they exist
            foreach ($children as $child) {
                $child['parent_id'] = $parentId;
                $child['created_at'] = now();
                $child['updated_at'] = now();
                unset($child['children']); // Remove children if nested deeper
                DB::table('material_categories')->insert($child);
            }
        }
    }

    /**
     * Seed default material categories
     *
     * @return void
     */
    protected function seedDefaultServices(): void
    {
        $materialCategories = [
            [
                'name' => 'Переніс даних',
            ],
            [
                'name' => 'Обстеження',
            ],
            [
                'name' => 'Профілактичні проходження',
            ],
            [
                'name' => 'Лікування карієсних хвороб/Реставрації',
            ],
            [
                'name' => 'Ендодонія',
            ],
            [
                'name' => 'Хірургія',
            ],
            [
                'name' => 'Ортопедія',
            ],
        ];

        // Check if we already have material categories to avoid duplicates
        $existingCategories = DB::table('price_categories')->count();
        
        if ($existingCategories > 0) {
            // Categories already exist, don't insert duplicates
            return;
        }

        foreach ($materialCategories as $category) {
            // Add timestamps
            $category['created_at'] = now();
            $category['updated_at'] = now();
            
            // Insert the parent category
            DB::table('price_categories')->insert($category);
        }
    }

    /**
     * Seed default units
     *
     * @return void
     */
    protected function seedDefaultUnits(): void
    {
        $units = [
            // Базові одиниці
            ['name' => 'Штука',      'short_name' => 'шт',     'code' => 'PCE', 'unit_qty' => 1],
            ['name' => 'Мілілітр',   'short_name' => 'мл',     'code' => 'MLT', 'unit_qty' => 1],
            ['name' => 'Грам',       'short_name' => 'г',      'code' => 'GRM', 'unit_qty' => 1],
            ['name' => 'Міліграм',   'short_name' => 'мг',     'code' => 'MGM', 'unit_qty' => 1],
            ['name' => 'Доза',       'short_name' => 'доз.',   'code' => 'DOS', 'unit_qty' => 1],

            // Медичні / Стоматологічні одиниці
            ['name' => 'Ампула',     'short_name' => 'амп.',   'code' => 'AMP', 'unit_qty' => 1],
            ['name' => 'Карпула',    'short_name' => 'карп.',  'code' => 'KRP', 'unit_qty' => 1],
            ['name' => 'Шприц',      'short_name' => 'шпр.',   'code' => 'SYR', 'unit_qty' => 1],
            ['name' => 'Капсула',    'short_name' => 'капс.',  'code' => 'CPS', 'unit_qty' => 1],
            ['name' => 'Флакон',     'short_name' => 'фл.',    'code' => 'VI',  'unit_qty' => 1],
            ['name' => 'Тюбик',      'short_name' => 'туба',   'code' => 'TUB', 'unit_qty' => 1],
            ['name' => 'Картридж',   'short_name' => 'картр.', 'code' => 'CT',  'unit_qty' => 1],

            // Упаковки та набори
            ['name' => 'Упаковка',   'short_name' => 'уп.',    'code' => 'NMP', 'unit_qty' => 1],
            ['name' => 'Коробка',    'short_name' => 'кор.',   'code' => 'BX',  'unit_qty' => 1],
            ['name' => 'Набір',      'short_name' => 'наб.',   'code' => 'SET', 'unit_qty' => 1],
            ['name' => 'Комплект',   'short_name' => 'компл.', 'code' => 'KPL', 'unit_qty' => 1],
            ['name' => 'Рулон',      'short_name' => 'рул.',   'code' => 'RO',  'unit_qty' => 1],
            ['name' => 'Блістер',    'short_name' => 'бліст.', 'code' => 'BL',  'unit_qty' => 1],
        ];


        // Check if we already have units to avoid duplicates
        $existingUnits = DB::table('units')->count();
        
        if ($existingUnits > 0) {
            // Units already exist, don't insert duplicates
            return;
        }

        // Insert default units with timestamps
        foreach ($units as $unit) {
            $unit['created_at'] = now();
            $unit['updated_at'] = now();
            DB::table('units')->insert($unit);
        }
    }

    /**
     * Seed default taxes
     *
     * @return void
     */
    protected function seedDefaultTaxes(): void
    {
        $taxes = [
            // VAT taxes
            ['name' => 'Без ПДВ', 'rate' => 0],
            ['name' => 'ПДВ 20%', 'rate' => 20],
            ['name' => 'ПДВ 7%', 'rate' => 7],
            
            // Single taxes
            ['name' => 'Єдиний податок 5%', 'rate' => 5],
            ['name' => 'Єдиний податок 3%', 'rate' => 3],
            
            // Other taxes
            ['name' => 'Страховий збір 2%', 'rate' => 2],
            ['name' => 'Сервісний збір 1.5%', 'rate' => 1.5],
        ];

        // Check if we already have taxes to avoid duplicates
        $existingTaxes = DB::table('taxes')->count();
        
        if ($existingTaxes > 0) {
            // Taxes already exist, don't insert duplicates
            return;
        }

        // Insert default taxes
        foreach ($taxes as $tax) {
            $tax['created_at'] = now();
            $tax['updated_at'] = now();
            DB::table('taxes')->insert($tax);
        }
    }

    /**
    * Create all document-related tables inside clinic schema
     * Create all document-related tables inside clinic schema
     * @return void
    */
    protected function createDefaultDocuments(): void
    {
        
        // Acts (Акты выполненных работ)
        DB::statement("
            CREATE TABLE IF NOT EXISTS acts (
                id BIGSERIAL PRIMARY KEY,
                filial_id BIGINT NOT NULL,
                act_number VARCHAR(50) NOT NULL,
                act_date TIMESTAMP NOT NULL,

                patient_id BIGINT NOT NULL,
                doctor_id BIGINT,
                visit_id BIGINT,
                currency_id BIGINT,

                total_amount NUMERIC(12,2) NOT NULL DEFAULT 0,

                status VARCHAR(20) NOT NULL DEFAULT 'draft'
                    CHECK (status IN ('draft', 'posted', 'cancelled')),

                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

                UNIQUE (filial_id, act_number)
            )
        ");

        // Act items
        DB::statement("
            CREATE TABLE IF NOT EXISTS act_items (
                id BIGSERIAL PRIMARY KEY,
                act_id BIGINT NOT NULL,
                service_id BIGINT NOT NULL,
                components JSONB,

                qty NUMERIC(12,2) NOT NULL DEFAULT 1 CHECK (qty > 0),
                price NUMERIC(12,2) NOT NULL CHECK (price >= 0),
                total NUMERIC(12,2) NOT NULL CHECK (total >= 0),

                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

                CONSTRAINT fk_act_items_act
                    FOREIGN KEY (act_id) REFERENCES acts(id) ON DELETE CASCADE
            )
        ");

         // Invoices (Приход/Расход)
        DB::statement("
            CREATE TABLE IF NOT EXISTS invoice_statuses (
                id BIGSERIAL PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Invoices (Приход/Расход)
        DB::statement("
            CREATE TABLE IF NOT EXISTS invoices (
                id BIGSERIAL PRIMARY KEY,
                filial_id BIGINT NOT NULL,
                store_id BIGINT NOT NULL,
                supplier_id BIGINT,
                customer_id BIGINT,
                currency_id BIGINT,
                currency_rate NUMERIC(12,2) NOT NULL DEFAULT 1,
                type VARCHAR(20) NOT NULL CHECK (type IN ('income', 'expense', 'transfer')),
                tax_id VARCHAR(100),
                invoice_number VARCHAR(100),
                invoice_date TIMESTAMP NOT NULL,
                ttn VARCHAR(100),
                total_amount NUMERIC(12,2) NOT NULL,
                
                total_net NUMERIC(14,2) NOT NULL DEFAULT 0,
                total_tax NUMERIC(14,2) NOT NULL DEFAULT 0,
                net_amount NUMERIC(14,2) NOT NULL DEFAULT 0,

                status VARCHAR(20) NOT NULL DEFAULT 'draft' CHECK (status IN ('draft', 'posted', 'cancelled')),
                document_type VARCHAR(20) NOT NULL CHECK (document_type IN ('income', 'expense', 'transfer', 'balance')),
                payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid' CHECK (payment_status IN ('unpaid', 'paid', 'partial')),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Invoice items
        DB::statement("
            CREATE TABLE IF NOT EXISTS invoice_items (
                id BIGSERIAL PRIMARY KEY,
                invoice_id BIGINT NOT NULL,
                material_id BIGINT NOT NULL,
                qty NUMERIC(12,2) NOT NULL,         -- количество по документу
                price NUMERIC(12,2) NOT NULL,
                price_per_unit NUMERIC(12,2) NOT NULL,
                total NUMERIC(12,2) NOT NULL,
                pack_qty NUMERIC(12,2) DEFAULT 1,   -- количество в упаковке
                fact_qty NUMERIC(12,2) DEFAULT 0,   -- фактически получено
                unit_id BIGINT,                      -- единица измерения материала
                pack_unit_id BIGINT,                 -- единица упаковки
                expiry_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Displacements (перемещения материалов)
        DB::statement("
            CREATE TABLE IF NOT EXISTS displacements (
                id BIGSERIAL PRIMARY KEY,
                filial_id BIGINT NOT NULL,
                store_from_id BIGINT,
                store_to_id BIGINT,
                disp_number VARCHAR(100),
                disp_date TIMESTAMP NOT NULL,
                status VARCHAR(50) DEFAULT 'draft',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Displacement items
        DB::statement("
            CREATE TABLE IF NOT EXISTS displacement_items (
                id BIGSERIAL PRIMARY KEY,
                displacement_id BIGINT NOT NULL,
                material_id BIGINT NOT NULL,
                qty NUMERIC(12,2) NOT NULL,        -- количество по документу
                pack_qty NUMERIC(12,2) DEFAULT 1,  -- количество в упаковке
                fact_qty NUMERIC(12,2) DEFAULT 0,  -- фактически перемещено
                unit_id BIGINT,                     -- единица измерения материала
                pack_unit_id BIGINT,                -- единица упаковки
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Supplier ledger (реестр расчетов с поставщиками)
        


        // Store batches (партии материалов)
        DB::statement("
            CREATE TABLE IF NOT EXISTS store_batches (
                id BIGSERIAL PRIMARY KEY,
                store_id BIGINT NOT NULL,
                material_id BIGINT NOT NULL,
                supplier_id BIGINT,
                producer_id BIGINT,
                invoice_id BIGINT NOT NULL,
                arrived_at DATE NOT NULL,
                qty NUMERIC(12,4) NOT NULL,
                qty_left NUMERIC(12,4) NOT NULL,
                fact_qty NUMERIC(12,4) NOT NULL,
                fact_qty_left NUMERIC(12,4) NOT NULL,
                price_per_unit NUMERIC(12,4) NOT NULL,
                
                uses_total NUMERIC(12,4) NULLABLE,
                uses_left NUMERIC(12,4) NULLABLE,

                source_type VARCHAR(50) NOT NULL,
                source_id BIGINT NOT NULL,
                source_item_id BIGINT NOT NULL,
                
                total NUMERIC(12,4) NOT NULL,
                expiry_date DATE NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS store_movements (
                id BIGSERIAL PRIMARY KEY,
                store_id BIGINT NOT NULL,
                material_id BIGINT NOT NULL,
                batch_id BIGINT NOT NULL,

                direction SMALLINT NOT NULL,
                -- 1 = приход
                -- -1 = расход
                qty NUMERIC(12,4) NOT NULL,
                fact_qty NUMERIC(12,4) NOT NULL,
                price_per_unit NUMERIC(12,4) NOT NULL,
                document_type VARCHAR(50),
                document_id BIGINT,
                act_item_id BIGINT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS supplier_movements (
                id BIGSERIAL PRIMARY KEY,
                supplier_id BIGINT NOT NULL,            -- Контрагент / поставщик
                document_type VARCHAR(50) NOT NULL,    -- Тип документа: invoice, credit и т.д.
                document_id BIGINT NOT NULL,           -- ID документа
                total_sum NUMERIC(14,2) NOT NULL,      -- Сумма по документу
                tax_type SMALLINT DEFAULT 1,            -- 1 = Без ПДВ, 2 = ПДВ 20%, и т.д.
                net_sum    numeric(14,2)  -- сумма без НДС
                tax_sum    numeric(14,2)  -- сумма НДС  
                currency_id BIGINT DEFAULT 1,  -- ссылка на валюту
                currency_rate numeric(14,2), 
                currency_amount numeric(14,2), 
                
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        ");

        DB::statement("
            CREATE INDEX IF NOT EXISTS idx_supplier_movements_supplier
            ON supplier_movements(supplier_id);
        ");

        DB::statement("
            CREATE INDEX IF NOT EXISTS idx_supplier_movements_document
            ON supplier_movements(document_type, document_id);
        ");

        DB::statement("
            CREATE INDEX IF NOT EXISTS idx_supplier_movements_created_at
            ON supplier_movements(created_at);
        ");

        DB::statement("
            CREATE INDEX IF NOT EXISTS idx_supplier_movements_tax_currency
            ON supplier_movements(tax_type, currency_id);
        ");


        // Payments
        DB::statement("
            CREATE TABLE IF NOT EXISTS payments (
                id BIGSERIAL PRIMARY KEY,
                filial_id BIGINT NOT NULL,
                patient_id BIGINT NOT NULL,
                act_id BIGINT,
                payment_date TIMESTAMP NOT NULL,
                payment_number VARCHAR(255),
                amount NUMERIC(12,2) NOT NULL,
                method VARCHAR(50),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Unified document operations log
        DB::statement("
            CREATE TABLE IF NOT EXISTS document_operations (
                id BIGSERIAL PRIMARY KEY,
                operation_date TIMESTAMP NOT NULL,
                operation_number VARCHAR(255),
                document_id BIGINT NOT NULL,
                document_type VARCHAR(255) NOT NULL,
                operation_dt VARCHAR(255),
                subconto_dt JSONB,
                operation_kt VARCHAR(255),
                subconto_kt JSONB,
                quantity DOUBLE PRECISION,
                amount DOUBLE PRECISION,
                comment TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Store balances
        DB::statement("
            CREATE TABLE store_balances (
                store_id bigint NOT NULL,
                material_id bigint NOT NULL,
                qty numeric(12,4) NOT NULL DEFAULT 0,
                fact_qty numeric(12,4) NOT NULL DEFAULT 0,
                updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (store_id, material_id)
            );
        ");

        // Visit services table — чтобы акт знал какие услуги в визите
        DB::statement("
            CREATE TABLE IF NOT EXISTS visit_services (
                id BIGSERIAL PRIMARY KEY,
                visit_id BIGINT NOT NULL,
                service_id BIGINT NOT NULL,
                qty NUMERIC(12,2) DEFAULT 1,
                price NUMERIC(12,2) NOT NULL,
                total NUMERIC(12,2) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Ввод остатков
        DB::statement("
            CREATE TABLE IF NOT EXISTS opening_balances (
                id BIGSERIAL PRIMARY KEY,
                filial_id BIGINT NOT NULL,
                store_id BIGINT NOT NULL,
                doc_number VARCHAR(50),
                doc_date TIMESTAMP NOT NULL,
                comment TEXT,
                status VARCHAR(50) DEFAULT 'draft',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS opening_balance_items (
                id BIGSERIAL PRIMARY KEY,
                opening_balance_id BIGINT NOT NULL,
                material_id BIGINT NOT NULL,
                qty NUMERIC(12,2) NOT NULL DEFAULT 0,
                pack_qty NUMERIC(12,2) DEFAULT 1,   -- количество в упаковке
                fact_qty NUMERIC(12,2) DEFAULT 0,  -- фактически получено
                price NUMERIC(12,2) DEFAULT 0,
                price_per_unit NUMERIC(12,2) DEFAULT 0,
                total NUMERIC(12,2) DEFAULT 0,
                unit_id BIGINT,                     -- единица измерения материала
                pack_unit_id BIGINT,                -- единица упаковки
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        DB::statement("
            CREATE TABLE money_in (
                id bigserial PRIMARY KEY,
                document_number varchar(50),
                document_date date NOT NULL,
                account_id bigint NOT NULL,
                amount numeric(14,2) NOT NULL,
                currency_id bigint DEFAULT 1,
                comment text,
                customer_id bigint NOT NULL,
                filial_id bigint NOT NULL,
                status varchar(50),
                created_at timestamp default now(),
                updated_at timestamp default now()
            );
        ");

        DB::statement("
            CREATE TABLE money_out (
                id bigserial PRIMARY KEY,
                document_number varchar(50),
                document_date date NOT NULL,
                account_id bigint NOT NULL,
                amount numeric(14,2) NOT NULL,
                currency_id bigint DEFAULT 1,
                comment text,
                customer_id bigint NOT NULL,
                filial_id bigint NOT NULL,
                status varchar(50),
                created_at timestamp default now(),
                updated_at timestamp default now()
            );
        ");

        DB::statement("
            CREATE TABLE money_movements (
                id bigserial PRIMARY KEY,
                account_id bigint NOT NULL,
                document_type varchar(50),
                document_id bigint,
                direction smallint, -- 1 приход / -1 расход
                amount numeric(14,2),
                created_at timestamp default now()
            );
        ");   

        // 🔹 Создаем вью для отчета по движениям с датой документа
        DB::statement("
            CREATE OR REPLACE VIEW store_movements_report AS
            SELECT 
                sm.id AS movement_id,
                sm.store_id,
                sm.material_id,
                sm.batch_id,
                sb.qty AS batch_qty,
                sb.qty_left AS batch_qty_left,
                sb.fact_qty AS batch_fact_qty,
                sb.fact_qty_left AS batch_fact_qty_left,
                sm.direction,
                sm.qty AS movement_qty,
                sm.fact_qty AS movement_fact_qty,
                sm.document_type,
                sm.document_id,
                sm.act_item_id,
                sm.price_per_unit,
                sm.created_at,
                COALESCE(
                    (SELECT invoice_date FROM invoices WHERE id = sm.document_id AND sm.document_type IN ('income', 'expense', 'transfer', 'invoice', 'balance')),
                    (SELECT disp_date FROM displacements WHERE id = sm.document_id AND sm.document_type = 'displacement'),
                    (SELECT doc_date FROM opening_balances WHERE id = sm.document_id AND sm.document_type = 'opening_balance'),
                    sm.created_at
                ) AS document_date
            FROM store_movements sm
            JOIN store_batches sb ON sb.id = sm.batch_id
        ");

        DB::statement("
            CREATE TABLE IF NOT EXISTS employee_salary_settings (
                id BIGSERIAL PRIMARY KEY,
                user_id BIGINT NOT NULL,
                base_salary NUMERIC(12, 2) DEFAULT 0.00,
                salary_type VARCHAR(20) DEFAULT 'hybrid',
                created_at TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT emp_salary_user_unique UNIQUE (user_id)
            );
        ");

        // 2. Таблиця процентів від виробітку по категоріях прайсу
        DB::statement("
            CREATE TABLE IF NOT EXISTS employee_category_commissions (
                id BIGSERIAL PRIMARY KEY,
                employee_salary_setting_id BIGINT NOT NULL,
                category_id BIGINT NOT NULL,
                percentage NUMERIC(5, 2) DEFAULT 0.00,
                created_at TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP,
                
                CONSTRAINT fk_emp_commissions_setting 
                    FOREIGN KEY (employee_salary_setting_id) 
                    REFERENCES employee_salary_settings(id) 
                    ON DELETE CASCADE,
                    
                CONSTRAINT fk_emp_commissions_category 
                    FOREIGN KEY (category_id) 
                    REFERENCES price_categories(id) 
                    ON DELETE CASCADE,
                    
                CONSTRAINT emp_category_unique UNIQUE (employee_salary_setting_id, category_id)
            );
        ");
    }


    protected function createSalaryTables(): void
    {
        // General payroll settings for each branch
        DB::statement("
        CREATE TABLE IF NOT EXISTS salary_settings (
            id BIGSERIAL PRIMARY KEY,

            filial_id BIGINT NOT NULL
                REFERENCES clinic_filials(id),

            shift_minutes INTEGER NOT NULL DEFAULT 240
                CHECK (shift_minutes > 0 AND shift_minutes <= 1440),

            deduct_material_cost BOOLEAN NOT NULL DEFAULT FALSE,

            admin_time_source VARCHAR(20) NOT NULL DEFAULT 'clinic_hours'
                CHECK (
                    admin_time_source IN (
                        'clinic_hours',
                        'appointments'
                    )
                ),

            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

            CONSTRAINT salary_settings_filial_unique
                UNIQUE (filial_id)
        );
    ");

        // Individual employee salary conditions
        DB::statement("
            CREATE TABLE IF NOT EXISTS salary_contracts (
                id BIGSERIAL PRIMARY KEY,
        
                user_id BIGINT NOT NULL
                    REFERENCES core.users(id),

                filial_id BIGINT NOT NULL
                    REFERENCES clinic_filials(id),
        
                fixed_salary NUMERIC(12,2)
                    CHECK (fixed_salary >= 0),
        
                fixed_salary_period VARCHAR(20)
                    CHECK (fixed_salary_period IN ('month', 'shift')),
        
                hourly_rate NUMERIC(12,2)
                    CHECK (hourly_rate >= 0),
        
                overtime_rate NUMERIC(12,2)
                    CHECK (overtime_rate >= 0),
        
                shift_minutes INTEGER
                    CHECK (shift_minutes > 0 AND shift_minutes <= 1440),
        
                service_percent_enabled BOOLEAN NOT NULL DEFAULT FALSE,
        
                deduct_material_cost BOOLEAN,
        
                valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
                valid_to DATE,
        
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        
                CHECK (valid_to IS NULL OR valid_to >= valid_from),
        
                CHECK (
                    (fixed_salary IS NULL AND fixed_salary_period IS NULL)
                    OR
                    (fixed_salary IS NOT NULL AND fixed_salary_period IS NOT NULL)
                )
            );
        ");

        DB::statement("
            CREATE UNIQUE INDEX IF NOT EXISTS salary_contracts_active_unique
                ON salary_contracts (user_id, filial_id)
            WHERE valid_to IS NULL;;
        ");

        // Individual service commission rates
        DB::statement("
            CREATE TABLE IF NOT EXISTS salary_service_rates (
                id BIGSERIAL PRIMARY KEY,
        
                salary_contract_id BIGINT NOT NULL
                    REFERENCES salary_contracts(id),
        
                pricing_id BIGINT NOT NULL
                    REFERENCES pricings(id),
        
                doctor_percent NUMERIC(5,2)
                    CHECK (doctor_percent BETWEEN 0 AND 100),
        
                assistant_percent NUMERIC(5,2)
                    CHECK (assistant_percent BETWEEN 0 AND 100),
        
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        
                CONSTRAINT salary_service_rates_unique
                    UNIQUE (salary_contract_id, service_id)
            );
        ");
    }

    
    /**
     * Create default roles for the clinic
     *
     * @return void
     */
    protected function createDefaultRoles(): void
    {
        $defaultRoles = ['ceo', 'ceo_filial', 'doctor', 'nurse', 'receptionist', 'patient'];
        
        foreach ($defaultRoles as $roleName) {
            DB::table('roles')->insert([
                'name' => $roleName,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }
    
    /**
     * Create default permissions for the clinic
     *
     * @return void
     */
    protected function createDefaultPermissions(): void
    {
        // Get default permissions from the Permissions class
        $defaultPermissions = \App\Constants\Permissions::DEFAULT_PERMISSIONS;
        
        foreach ($defaultPermissions as $permissionName) {
            DB::table('permissions')->insert([
                'name' => $permissionName,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }
    
    /**
     * Create default currencies for the clinic
     *
     * @return void
     */
    protected function createDefaultCurrencies(int $clinicId): void
    {
        // Create default currencies
        $defaultCurrencies = [
            ['name' => 'USD', 'symbol' => '$'],
            ['name' => 'EUR', 'symbol' => '€'],
            ['name' => 'UAH', 'symbol' => '₴'],
        ];
        
        foreach ($defaultCurrencies as $currency) {
            // Insert currency
            $currencyId = DB::table('currencies')->insertGetId([
                'name' => $currency['name'],
                'symbol' => $currency['symbol'],
                'created_at' => now(),
                'updated_at' => now()
            ]);
            
            // Insert default exchange rate (1:1 for base currency)
            DB::table('currency_exchanges')->insert([
                'clinic_id' => $clinicId,
                'currency_id' => $currencyId,
                'rate_value' => 1.0000,
                'rate_date' => now(),
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }

    /**
     * Create default store for the clinic
     *
     * @param int $clinicId
     * @return void
     */
    protected function createDefaultStore(int $clinicId): void
    {
        DB::table('stores')->insert([
            'name' => 'Main Store',
            'is_main' => true,
            'clinic_id' => $clinicId,
            'created_at' => now(),
            'updated_at' => now()
        ]);
    }

    /**
     * Create default patient statuses for the clinic
     *
     * @param int $clinicId
     * @return void
     */
    protected function createDefaultVisitScheduleStatuses(int $clinicId): void
    {
        $statuses = [
            'planned',
            'confirm',
            'done',
            'missed',
            'postponed',
            'noanswer',
            'late',
            'inclinic',
            'incabinet',
            'decline',
        ];

        foreach ($statuses as $status) {
            DB::table('visit_schedule_statuses')->insert([
                'name' => $status,
                'color' => '#000000',
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }

    

    /**
     * Create default patient statuses for the clinic
     *
     * @param int $clinicId
     * @return void
     */
    protected function createDefaultInvoiceStatuses(int $clinicId): void
    {
        $statuses = [
            'planned',
            'confirm',
            'done',
            'missed',
            'postponed',
            'noanswer',
            'late',
            'inclinic',
            'incabinet',
            'decline',
        ];

        foreach ($statuses as $status) {
            DB::table('patient_statuses')->insert([
                'name' => $status,
                'discount' => 0,
                'clinic_id' => $clinicId,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }
    }

    /**
     * Seed default payment methods
     *
     * @return void
     */
    protected function seedDefaultPaymentMethods(): void
    {
        $methods = [
            ['name' => 'Каса (Готівка)'],
            ['name' => 'Банківська карта'],
            ['name' => 'Безготівковий розрахунок'],
            ['name' => 'Страхова'],
        ];

        $existing = DB::table('payment_methods')->count();
        if ($existing > 0) return;

        foreach ($methods as $method) {
            $method['created_at'] = now();
            $method['updated_at'] = now();
            DB::table('payment_methods')->insert($method);
        }
    }
}

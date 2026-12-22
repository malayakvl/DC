-- Tenant indexes from the PostgreSQL schema dump.
-- Run after 01-08 with search_path set to the new tenant schema.
-- Primary key and unique constraint indexes are created separately.
-- clinic_filial_user_unique is created in 01_core.sql.


-- ============================================================
-- Audit logs
-- ============================================================

CREATE INDEX audit_logs_clinic_id_created_at_idx
    ON audit_logs USING btree (clinic_id, created_at);

CREATE INDEX audit_logs_created_at_idx
    ON audit_logs USING btree (created_at);

CREATE INDEX audit_logs_entity_type_entity_id_idx
    ON audit_logs USING btree (entity_type, entity_id);

CREATE INDEX audit_logs_user_id_created_at_idx
    ON audit_logs USING btree (user_id, created_at);


-- ============================================================
-- Chat
-- ============================================================

CREATE INDEX ch_conversation_participants_user_id_conversation_id_index
    ON ch_conversation_participants USING btree (user_id, conversation_id);

CREATE INDEX ch_conversations_type_created_at_index
    ON ch_conversations USING btree (type, created_at);

CREATE INDEX ch_messages_conversation_id_created_at_index
    ON ch_messages USING btree (conversation_id, created_at);

CREATE INDEX ch_user_blocks_blocked_user_id_index
    ON ch_user_blocks USING btree (blocked_user_id);


-- ============================================================
-- Act material financials
-- ============================================================

CREATE INDEX idx_amf_store_material_date
    ON act_material_financials USING btree (store_id, material_id, created_at);

CREATE INDEX idx_amf_batch
    ON act_material_financials USING btree (batch_id);

CREATE INDEX idx_amf_material
    ON act_material_financials USING btree (material_id);

CREATE INDEX idx_amf_service_financial
    ON act_material_financials USING btree (act_service_financial_id);


-- ============================================================
-- Act service financials
-- ============================================================

CREATE INDEX idx_asf_act
    ON act_service_financials USING btree (act_id);

CREATE INDEX idx_asf_doctor_date
    ON act_service_financials USING btree (doctor_id, performed_at);

CREATE INDEX idx_asf_filial_date
    ON act_service_financials USING btree (filial_id, performed_at);

CREATE INDEX idx_asf_patient_date
    ON act_service_financials USING btree (patient_id, performed_at);

CREATE INDEX idx_asf_pricing_date
    ON act_service_financials USING btree (pricing_id, performed_at);


-- ============================================================
-- Patient discounts
-- ============================================================

CREATE INDEX idx_discount_services_pricing
    ON patient_discount_services USING btree (pricing_id);

CREATE INDEX idx_patient_discounts_status
    ON patient_discounts USING btree (discount_status_id);

CREATE UNIQUE INDEX uq_patient_discounts_active
    ON patient_discounts USING btree (patient_id, discount_status_id)
    WHERE (is_active = true);


-- ============================================================
-- Employee education
-- ============================================================

CREATE INDEX idx_employee_educations_user_id
    ON employee_educations USING btree (user_id);


-- ============================================================
-- Inventory
-- ============================================================

CREATE INDEX inventories_filial_date_idx
    ON inventories USING btree (filial_id, document_date DESC, id DESC);

CREATE INDEX inventories_store_date_idx
    ON inventories USING btree (store_id, document_date DESC, id DESC);

CREATE INDEX idx_sms_material_id
    ON store_material_settings USING btree (material_id);

CREATE INDEX idx_store_batches_parent_id
    ON store_batches USING btree (parent_batch_id);

CREATE INDEX idx_store_batches_store_material
    ON store_batches USING btree (store_id, material_id);

CREATE INDEX idx_store_movements_store_material_date
    ON store_movements USING btree (store_id, material_id, created_at);


-- ============================================================
-- Supplier movements
-- ============================================================

CREATE INDEX idx_supplier_movements_created_at
    ON supplier_movements USING btree (created_at);

CREATE INDEX idx_supplier_movements_document
    ON supplier_movements USING btree (document_type, document_id);

CREATE INDEX idx_supplier_movements_supplier
    ON supplier_movements USING btree (supplier_id);

CREATE INDEX idx_supplier_movements_tax_currency
    ON supplier_movements USING btree (tax_type, currency_id);


-- ============================================================
-- Treatment plans
-- ============================================================

CREATE INDEX idx_treatment_plan_items_stage
    ON treatment_plan_items USING btree (stage_id);

CREATE INDEX idx_treatment_plans_patient
    ON treatment_plans USING btree (patient_id);


-- ============================================================
-- Invoice items and material kits
-- ============================================================

CREATE INDEX invoice_items_parent_item_idx
    ON invoice_items USING btree (parent_item_id)
    WHERE (parent_item_id IS NOT NULL);

CREATE INDEX material_kit_items_material_id_idx
    ON material_kit_items USING btree (material_id);


-- ============================================================
-- Patient documents and access
-- ============================================================

CREATE INDEX patient_documents_category_idx
    ON patient_documents USING btree (category);

CREATE INDEX patient_documents_patient_id_idx
    ON patient_documents USING btree (patient_id);

CREATE UNIQUE INDEX patient_login_links_token_uq
    ON patient_login_links USING btree (token);


-- ============================================================
-- Salary contracts
-- ============================================================

CREATE UNIQUE INDEX salary_contracts_active_unique
    ON salary_contracts USING btree (user_id, filial_id)
    WHERE (valid_to IS NULL);
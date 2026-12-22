-- Apply after 01–07, in the same transaction.
-- search_path must contain ONLY the newly created tenant schema.
-- Shared references are explicitly qualified as core.users.

-- UNIQUE constraints not already defined in 01–07.

ALTER TABLE ONLY ch_conversation_participants
    ADD CONSTRAINT ch_conversation_participants_conversation_id_user_id_unique UNIQUE (conversation_id, user_id);

ALTER TABLE ONLY ch_favorites
    ADD CONSTRAINT ch_favorites_user_id_favorite_user_id_unique UNIQUE (user_id, favorite_user_id);

ALTER TABLE ONLY ch_message_user_states
    ADD CONSTRAINT ch_message_user_states_message_id_user_id_unique UNIQUE (message_id, user_id);

ALTER TABLE ONLY ch_user_blocks
    ADD CONSTRAINT ch_user_blocks_blocker_id_blocked_user_id_unique UNIQUE (blocker_id, blocked_user_id);

ALTER TABLE ONLY employee_category_commissions
    ADD CONSTRAINT emp_category_unique UNIQUE (employee_salary_setting_id, category_id);

ALTER TABLE ONLY employee_salary_settings
    ADD CONSTRAINT emp_salary_user_unique UNIQUE (user_id);

ALTER TABLE ONLY material_categories
    ADD CONSTRAINT material_categories_parent_name_unique UNIQUE NULLS NOT DISTINCT (parent_id, name);

ALTER TABLE ONLY material_kit_items
    ADD CONSTRAINT material_kit_items_unique UNIQUE (kit_id, material_id);

ALTER TABLE ONLY materials
    ADD CONSTRAINT materials_producer_name_unique UNIQUE (producer_id, name);

ALTER TABLE ONLY patient_filial_user
    ADD CONSTRAINT patient_filial_user_user_id_filial_id_key UNIQUE (user_id, filial_id);

ALTER TABLE ONLY producers
    ADD CONSTRAINT producers_name_unique UNIQUE (name);

ALTER TABLE ONLY salary_service_rates
    ADD CONSTRAINT salary_service_rates_unique UNIQUE (salary_contract_id, pricing_id);

ALTER TABLE ONLY salary_settings
    ADD CONSTRAINT salary_settings_filial_unique UNIQUE (filial_id);

ALTER TABLE ONLY units
    ADD CONSTRAINT units_code_unique UNIQUE (code);

ALTER TABLE ONLY patient_discount_services
    ADD CONSTRAINT uq_discount_status_pricing UNIQUE (discount_status_id, pricing_id);

ALTER TABLE ONLY inventories
    ADD CONSTRAINT inventories_filial_number_unique UNIQUE (filial_id, document_number);

-- Foreign keys.

ALTER TABLE ONLY ch_conversation_participants
    ADD CONSTRAINT ch_conversation_participants_conversation_id_foreign FOREIGN KEY (conversation_id) REFERENCES ch_conversations(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_conversation_participants
    ADD CONSTRAINT ch_conversation_participants_user_id_foreign FOREIGN KEY (user_id) REFERENCES core.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_conversations
    ADD CONSTRAINT ch_conversations_created_by_foreign FOREIGN KEY (created_by) REFERENCES core.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_favorites
    ADD CONSTRAINT ch_favorites_favorite_user_id_foreign FOREIGN KEY (favorite_user_id) REFERENCES core.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_favorites
    ADD CONSTRAINT ch_favorites_user_id_foreign FOREIGN KEY (user_id) REFERENCES core.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_message_user_states
    ADD CONSTRAINT ch_message_user_states_message_id_foreign FOREIGN KEY (message_id) REFERENCES ch_messages(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_message_user_states
    ADD CONSTRAINT ch_message_user_states_user_id_foreign FOREIGN KEY (user_id) REFERENCES core.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_messages
    ADD CONSTRAINT ch_messages_conversation_id_foreign FOREIGN KEY (conversation_id) REFERENCES ch_conversations(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_messages
    ADD CONSTRAINT ch_messages_forwarded_from_message_id_foreign FOREIGN KEY (forwarded_from_message_id) REFERENCES ch_messages(id) ON DELETE SET NULL;

ALTER TABLE ONLY ch_messages
    ADD CONSTRAINT ch_messages_reply_to_message_id_foreign FOREIGN KEY (reply_to_message_id) REFERENCES ch_messages(id) ON DELETE SET NULL;

ALTER TABLE ONLY ch_messages
    ADD CONSTRAINT ch_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES core.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY ch_user_settings
    ADD CONSTRAINT ch_user_settings_user_id_foreign FOREIGN KEY (user_id) REFERENCES core.users(id) ON DELETE CASCADE;

ALTER TABLE ONLY employee_educations
    ADD CONSTRAINT employee_educations_user_id_fkey FOREIGN KEY (user_id) REFERENCES core.users(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_items
    ADD CONSTRAINT fk_act_items_act FOREIGN KEY (act_id) REFERENCES acts(id) ON DELETE CASCADE;

ALTER TABLE ONLY act_material_financials
    ADD CONSTRAINT fk_amf_batch FOREIGN KEY (batch_id) REFERENCES store_batches(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_material_financials
    ADD CONSTRAINT fk_amf_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_material_financials
    ADD CONSTRAINT fk_amf_movement FOREIGN KEY (movement_id) REFERENCES store_movements(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_material_financials
    ADD CONSTRAINT fk_amf_service_financial FOREIGN KEY (act_service_financial_id) REFERENCES act_service_financials(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_material_financials
    ADD CONSTRAINT fk_amf_store FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_service_financials
    ADD CONSTRAINT fk_asf_act FOREIGN KEY (act_id) REFERENCES acts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_service_financials
    ADD CONSTRAINT fk_asf_act_item FOREIGN KEY (act_item_id) REFERENCES act_items(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_service_financials
    ADD CONSTRAINT fk_asf_patient_discount FOREIGN KEY (patient_discount_id) REFERENCES patient_discounts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY act_service_financials
    ADD CONSTRAINT fk_asf_pricing FOREIGN KEY (pricing_id) REFERENCES pricings(id) ON DELETE RESTRICT;

ALTER TABLE ONLY patient_discount_services
    ADD CONSTRAINT fk_discount_services_pricing FOREIGN KEY (pricing_id) REFERENCES pricings(id) ON DELETE CASCADE;

ALTER TABLE ONLY patient_discount_services
    ADD CONSTRAINT fk_discount_services_status FOREIGN KEY (discount_status_id) REFERENCES patient_discount_statuses(id) ON DELETE CASCADE;

ALTER TABLE ONLY employee_category_commissions
    ADD CONSTRAINT fk_emp_commissions_category FOREIGN KEY (category_id) REFERENCES price_categories(id) ON DELETE CASCADE;

ALTER TABLE ONLY employee_category_commissions
    ADD CONSTRAINT fk_emp_commissions_setting FOREIGN KEY (employee_salary_setting_id) REFERENCES employee_salary_settings(id) ON DELETE CASCADE;

ALTER TABLE ONLY phones
    ADD CONSTRAINT fk_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE;

ALTER TABLE ONLY patient_discounts
    ADD CONSTRAINT fk_patient_discounts_created_by FOREIGN KEY (created_by) REFERENCES core.users(id) ON DELETE RESTRICT;

ALTER TABLE ONLY patient_discounts
    ADD CONSTRAINT fk_patient_discounts_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE;

ALTER TABLE ONLY patient_discounts
    ADD CONSTRAINT fk_patient_discounts_status FOREIGN KEY (discount_status_id) REFERENCES patient_discount_statuses(id) ON DELETE RESTRICT;

ALTER TABLE ONLY invoice_items
    ADD CONSTRAINT invoice_items_parent_fkey FOREIGN KEY (parent_item_id, invoice_id) REFERENCES invoice_items(id, invoice_id) ON DELETE CASCADE;

ALTER TABLE ONLY material_kit_items
    ADD CONSTRAINT material_kit_items_kit_id_fkey FOREIGN KEY (kit_id) REFERENCES materials(id) ON DELETE CASCADE;

ALTER TABLE ONLY material_kit_items
    ADD CONSTRAINT material_kit_items_material_id_fkey FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT;

ALTER TABLE ONLY patient_filial_user
    ADD CONSTRAINT patient_filial_user_filial_id_fkey FOREIGN KEY (filial_id) REFERENCES clinic_filials(id);

ALTER TABLE ONLY patient_filial_user
    ADD CONSTRAINT patient_filial_user_user_id_fkey FOREIGN KEY (user_id) REFERENCES core.users(id);

ALTER TABLE ONLY patient_login_links
    ADD CONSTRAINT patient_login_links_patient_fk FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE;

ALTER TABLE ONLY patient_treatments
    ADD CONSTRAINT patient_treatments_stage_id_fkey FOREIGN KEY (stage_id) REFERENCES patient_treatments(id) ON DELETE SET NULL;

ALTER TABLE ONLY salary_contracts
    ADD CONSTRAINT salary_contracts_filial_id_fkey FOREIGN KEY (filial_id) REFERENCES clinic_filials(id);

ALTER TABLE ONLY salary_contracts
    ADD CONSTRAINT salary_contracts_user_id_fkey FOREIGN KEY (user_id) REFERENCES core.users(id);

ALTER TABLE ONLY salary_service_rates
    ADD CONSTRAINT salary_service_rates_pricing_id_fkey FOREIGN KEY (pricing_id) REFERENCES pricings(id);

ALTER TABLE ONLY salary_service_rates
    ADD CONSTRAINT salary_service_rates_salary_contract_id_fkey FOREIGN KEY (salary_contract_id) REFERENCES salary_contracts(id);

ALTER TABLE ONLY salary_settings
    ADD CONSTRAINT salary_settings_filial_id_fkey FOREIGN KEY (filial_id) REFERENCES clinic_filials(id);

ALTER TABLE ONLY service_components
    ADD CONSTRAINT service_components_service_id_fkey FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE;

ALTER TABLE ONLY store_material_settings
    ADD CONSTRAINT sms_material_fkey FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT;

ALTER TABLE ONLY store_material_settings
    ADD CONSTRAINT sms_store_fkey FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE RESTRICT;

ALTER TABLE ONLY store_balances
    ADD CONSTRAINT store_balances_material_fkey FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT;

ALTER TABLE ONLY store_balances
    ADD CONSTRAINT store_balances_store_fkey FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE RESTRICT;

ALTER TABLE ONLY store_batches
    ADD CONSTRAINT store_batches_material_fkey FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT;

ALTER TABLE ONLY store_batches
    ADD CONSTRAINT store_batches_parent_batch_id_fkey FOREIGN KEY (parent_batch_id) REFERENCES store_batches(id);

ALTER TABLE ONLY store_batches
    ADD CONSTRAINT store_batches_store_fkey FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE RESTRICT;

ALTER TABLE ONLY store_movements
    ADD CONSTRAINT store_movements_batch_identity_fkey FOREIGN KEY (batch_id, store_id, material_id) REFERENCES store_batches(id, store_id, material_id) ON DELETE RESTRICT;

ALTER TABLE ONLY treatment_plan_items
    ADD CONSTRAINT treatment_plan_items_stage_id_fkey FOREIGN KEY (stage_id) REFERENCES treatment_plan_stages(id) ON DELETE CASCADE;

ALTER TABLE ONLY treatment_plan_stages
    ADD CONSTRAINT treatment_plan_stages_linked_treatment_stage_id_fkey FOREIGN KEY (linked_treatment_stage_id) REFERENCES patient_treatments(id) ON DELETE SET NULL;

ALTER TABLE ONLY treatment_plan_stages
    ADD CONSTRAINT treatment_plan_stages_plan_id_fkey FOREIGN KEY (plan_id) REFERENCES treatment_plans(id) ON DELETE CASCADE;

ALTER TABLE ONLY treatment_plans
    ADD CONSTRAINT treatment_plans_source_formula_treatment_id_fkey FOREIGN KEY (source_formula_treatment_id) REFERENCES patient_treatments(id) ON DELETE SET NULL;

-- Inventory documents.

ALTER TABLE ONLY inventories
    ADD CONSTRAINT inventories_filial_fkey FOREIGN KEY (filial_id) REFERENCES clinic_filials(id) ON DELETE RESTRICT;

ALTER TABLE ONLY inventories
    ADD CONSTRAINT inventories_store_fkey FOREIGN KEY (store_id) REFERENCES stores(id) ON DELETE RESTRICT;

ALTER TABLE ONLY inventories
    ADD CONSTRAINT inventories_created_by_fkey FOREIGN KEY (created_by) REFERENCES core.users(id) ON DELETE RESTRICT;

ALTER TABLE ONLY inventories
    ADD CONSTRAINT inventories_posted_by_fkey FOREIGN KEY (posted_by) REFERENCES core.users(id) ON DELETE RESTRICT;

-- Apply after 01–07, in the same transaction.
-- search_path must contain ONLY the newly created tenant schema.
-- Shared references are explicitly qualified as core.users.

ALTER TABLE ONLY acts
    ADD CONSTRAINT acts_filial_id_act_number_key UNIQUE (filial_id, act_number);

ALTER TABLE ONLY ch_conversation_participants
    ADD CONSTRAINT ch_conversation_participants_conversation_id_user_id_unique UNIQUE (conversation_id, user_id);

ALTER TABLE ONLY ch_favorites
    ADD CONSTRAINT ch_favorites_user_id_favorite_user_id_unique UNIQUE (user_id, favorite_user_id);

ALTER TABLE ONLY ch_message_user_states
    ADD CONSTRAINT ch_message_user_states_message_id_user_id_unique UNIQUE (message_id, user_id);

ALTER TABLE ONLY ch_user_blocks
    ADD CONSTRAINT ch_user_blocks_blocker_id_blocked_user_id_unique UNIQUE (blocker_id, blocked_user_id);

ALTER TABLE ONLY patient_filial_user
    ADD CONSTRAINT patient_filial_user_user_id_filial_id_key UNIQUE (user_id, filial_id);

ALTER TABLE ONLY salary_service_rates
    ADD CONSTRAINT salary_service_rates_unique UNIQUE (salary_contract_id, pricing_id);

ALTER TABLE ONLY salary_settings
    ADD CONSTRAINT salary_settings_filial_unique UNIQUE (filial_id);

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

ALTER TABLE ONLY act_items
    ADD CONSTRAINT fk_act_items_act FOREIGN KEY (act_id) REFERENCES acts(id) ON DELETE CASCADE;

ALTER TABLE ONLY phones
    ADD CONSTRAINT fk_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE;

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

ALTER TABLE ONLY store_batches
    ADD CONSTRAINT store_batches_parent_batch_id_fkey FOREIGN KEY (parent_batch_id) REFERENCES store_batches(id);

ALTER TABLE ONLY treatment_plan_items
    ADD CONSTRAINT treatment_plan_items_stage_id_fkey FOREIGN KEY (stage_id) REFERENCES treatment_plan_stages(id) ON DELETE CASCADE;

ALTER TABLE ONLY treatment_plan_stages
    ADD CONSTRAINT treatment_plan_stages_linked_treatment_stage_id_fkey FOREIGN KEY (linked_treatment_stage_id) REFERENCES patient_treatments(id) ON DELETE SET NULL;

ALTER TABLE ONLY treatment_plan_stages
    ADD CONSTRAINT treatment_plan_stages_plan_id_fkey FOREIGN KEY (plan_id) REFERENCES treatment_plans(id) ON DELETE CASCADE;

ALTER TABLE ONLY treatment_plans
    ADD CONSTRAINT treatment_plans_source_formula_treatment_id_fkey FOREIGN KEY (source_formula_treatment_id) REFERENCES patient_treatments(id) ON DELETE SET NULL;

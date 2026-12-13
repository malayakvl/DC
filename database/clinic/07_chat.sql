-- 07_chat.sql — tenant-local chat tables
-- Additional constraints and indexes are installed separately.

CREATE TABLE ch_conversation_participants (
    id uuid NOT NULL,
    conversation_id uuid NOT NULL,
    user_id bigint NOT NULL,
    role character varying(20) DEFAULT 'member'::character varying NOT NULL,
    permissions json,
    last_read_at timestamp(0) without time zone,
    is_pinned boolean DEFAULT false NOT NULL,
    pin_order integer,
    hidden_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT ch_conversation_participants_pkey PRIMARY KEY (id)
);

CREATE TABLE ch_conversations (
    id uuid NOT NULL,
    type character varying(20) DEFAULT 'direct'::character varying NOT NULL,
    name character varying(255),
    description text,
    avatar character varying(255),
    created_by bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    receiver_by bigint,
    CONSTRAINT ch_conversations_pkey PRIMARY KEY (id)
);

CREATE TABLE ch_favorites (
    id uuid NOT NULL,
    user_id bigint NOT NULL,
    favorite_user_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT ch_favorites_pkey PRIMARY KEY (id)
);

CREATE TABLE ch_message_user_states (
    id uuid NOT NULL,
    message_id uuid NOT NULL,
    user_id bigint NOT NULL,
    hidden_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT ch_message_user_states_pkey PRIMARY KEY (id)
);

CREATE TABLE ch_messages (
    id uuid NOT NULL,
    conversation_id uuid NOT NULL,
    user_id bigint NOT NULL,
    kind character varying(20) DEFAULT 'user'::character varying NOT NULL,
    body text,
    attachment json,
    system_event json,
    edited_at timestamp(0) without time zone,
    reply_to_message_id uuid,
    forwarded_from_message_id uuid,
    deleted_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    read_at timestamp(0) without time zone DEFAULT NULL::timestamp without time zone,
    CONSTRAINT ch_messages_pkey PRIMARY KEY (id)
);

CREATE TABLE ch_user_blocks (
    id uuid NOT NULL,
    blocker_id bigint NOT NULL,
    blocked_user_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT ch_user_blocks_pkey PRIMARY KEY (id)
);

CREATE TABLE ch_user_settings (
    user_id bigint NOT NULL,
    avatar character varying(255) DEFAULT 'avatar.png'::character varying NOT NULL,
    dark_mode boolean DEFAULT false NOT NULL,
    messenger_color character varying(255),
    theme_preferences json,
    chat_background character varying(255),
    active_status boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT ch_user_settings_pkey PRIMARY KEY (user_id)
);

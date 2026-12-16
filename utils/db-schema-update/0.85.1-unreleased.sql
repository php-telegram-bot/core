-- Bot API 7.2: updates from connected business accounts.

CREATE TABLE IF NOT EXISTS `business_connection` (
  `id` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'Unique identifier of the business connection, compared case-sensitively',
  `user_id` bigint NULL COMMENT 'Business account user that created the business connection',
  `user_chat_id` bigint NOT NULL COMMENT 'Identifier of a private chat with the user who created the business connection',
  `date` timestamp NULL DEFAULT NULL COMMENT 'Date the connection was established',
  `can_reply` tinyint(1) DEFAULT 0 COMMENT 'True, if the bot can act on behalf of the business account in chats that were active in the last 24 hours',
  `is_enabled` tinyint(1) DEFAULT 0 COMMENT 'True, if the connection is active',
  `created_at` timestamp NULL DEFAULT NULL COMMENT 'Entry date creation',
  `updated_at` timestamp NULL DEFAULT NULL COMMENT 'Entry date update',

  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),

  FOREIGN KEY (`user_id`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `business_message` (
  `id` bigint UNSIGNED AUTO_INCREMENT COMMENT 'Unique identifier for this entry',
  `business_connection_id` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'Unique identifier of the business connection from which the message was received',
  `chat_id` bigint NOT NULL COMMENT 'Chat of the business account the message belongs to. It is not a chat of the bot, so it has no row in the chat table',
  `message_id` bigint UNSIGNED NOT NULL COMMENT 'Unique message identifier inside the chat',
  `user_id` bigint NULL COMMENT 'Sender of the message',
  `sender_business_bot` bigint NULL COMMENT 'The bot that sent the message on behalf of the business account',
  `date` timestamp NULL DEFAULT NULL COMMENT 'Date the message was sent',
  `edit_date` timestamp NULL DEFAULT NULL COMMENT 'Date the message was last edited, for an edited message',
  `is_from_offline` tinyint(1) DEFAULT 0 COMMENT 'True, if the message was sent by an implicit action, for example as an away or a greeting business message, or as a scheduled message',
  `text` TEXT NULL COMMENT 'For text messages, the actual UTF-8 text of the message',
  `caption` TEXT NULL COMMENT 'Caption for the animation, audio, document, photo, video or voice',
  `message` MEDIUMTEXT NOT NULL COMMENT 'The whole message as JSON',
  `created_at` timestamp NULL DEFAULT NULL COMMENT 'Entry date creation',

  PRIMARY KEY (`id`),
  KEY `business_connection_id` (`business_connection_id`),
  KEY `chat_message_id` (`chat_id`, `message_id`),
  KEY `user_id` (`user_id`),
  KEY `sender_business_bot` (`sender_business_bot`),

  FOREIGN KEY (`user_id`) REFERENCES `user` (`id`),
  FOREIGN KEY (`sender_business_bot`) REFERENCES `user` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

CREATE TABLE IF NOT EXISTS `deleted_business_messages` (
  `id` bigint UNSIGNED AUTO_INCREMENT COMMENT 'Unique identifier for this entry',
  `business_connection_id` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL COMMENT 'Unique identifier of the business connection',
  `chat_id` bigint NOT NULL COMMENT 'Chat of the business account the messages were deleted from. It is not a chat of the bot, so it has no row in the chat table',
  `message_ids` TEXT NOT NULL COMMENT 'Identifiers of the deleted messages in the chat, as a JSON array',
  `created_at` timestamp NULL DEFAULT NULL COMMENT 'Entry date creation',

  PRIMARY KEY (`id`),
  KEY `business_connection_id` (`business_connection_id`),
  KEY `chat_id` (`chat_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;

ALTER TABLE `telegram_update`
    ADD COLUMN `business_connection_id` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL COMMENT 'The bot was connected to or disconnected from a business account, or a user edited an existing connection with the bot' AFTER `chat_boost_removed_id`,
    ADD COLUMN `business_message_id` BIGINT UNSIGNED NULL COMMENT 'New non-service message from a connected business account' AFTER `business_connection_id`,
    ADD COLUMN `edited_business_message_id` BIGINT UNSIGNED NULL COMMENT 'New version of a message from a connected business account' AFTER `business_message_id`,
    ADD COLUMN `deleted_business_messages_id` BIGINT UNSIGNED NULL COMMENT 'Messages were deleted from a connected business account' AFTER `edited_business_message_id`,
    ADD FOREIGN KEY (`business_connection_id`) REFERENCES `business_connection` (`id`),
    ADD FOREIGN KEY (`business_message_id`) REFERENCES `business_message` (`id`),
    ADD FOREIGN KEY (`edited_business_message_id`) REFERENCES `business_message` (`id`),
    ADD FOREIGN KEY (`deleted_business_messages_id`) REFERENCES `deleted_business_messages` (`id`);

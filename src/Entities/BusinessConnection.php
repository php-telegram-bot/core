<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Longman\TelegramBot\Entities;

/**
 * Class BusinessConnection
 *
 * Describes the connection of the bot with a business account.
 *
 * @link https://core.telegram.org/bots/api#businessconnection
 *
 * @method string getId()         Unique identifier of the business connection
 * @method User   getUser()       Business account user that created the business connection
 * @method int    getUserChatId() Identifier of a private chat with the user who created the business connection
 * @method int    getDate()       Date the connection was established in Unix time
 * @method bool   getIsEnabled()  True, if the connection is active
 */
class BusinessConnection extends Entity
{
    /**
     * {@inheritdoc}
     */
    protected function subEntities(): array
    {
        return [
            'user' => User::class,
        ];
    }

    /**
     * True, if the bot can act on behalf of the business account in chats that were active in the last 24 hours
     *
     * Bot API 9.0 replaced the field can_reply with the object rights, which is what Telegram sends today.
     * So the value is read from rights when can_reply is absent, where a right that is not listed is not granted.
     *
     * @return bool|null Null when the connection carries neither can_reply nor rights
     */
    public function getCanReply(): ?bool
    {
        $can_reply = $this->getProperty('can_reply');
        if ($can_reply !== null) {
            return (bool) $can_reply;
        }

        $rights = $this->getProperty('rights');
        if (is_array($rights)) {
            return (bool) ($rights['can_reply'] ?? false);
        }

        return null;
    }
}

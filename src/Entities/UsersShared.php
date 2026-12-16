<?php

namespace Longman\TelegramBot\Entities;

/**
 * This object contains information about the users whose identifiers were shared with the bot using a KeyboardButtonRequestUsers button.
 *
 * @link https://core.telegram.org/bots/api#usersshared
 *
 * @method int          getRequestId() Identifier of the request
 * @method SharedUser[] getUsers()     Information about users shared with the bot.
 */
class UsersShared extends Entity
{
    /**
     * {@inheritdoc}
     */
    protected function subEntities(): array
    {
        return [
            'users' => [SharedUser::class],
        ];
    }

    /**
     * Identifiers of the shared users
     *
     * Bot API 7.2 replaced the field user_ids with users, so the identifiers are read from users when user_ids is absent.
     *
     * @deprecated Use getUsers() instead.
     *
     * @return int[]|null
     */
    public function getUserIds(): ?array
    {
        $user_ids = $this->getProperty('user_ids');
        if ($user_ids !== null) {
            return $user_ids;
        }

        if ($this->getProperty('users') === null) {
            return null;
        }

        return array_map(static fn (SharedUser $user): int => $user->getUserId(), $this->getUsers());
    }
}

<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Dummy\NameResolution\Types;

use Longman\TelegramBot\Commands\SystemCommand;
use Longman\TelegramBot\Entities\ServerResponse;

/**
 * Custom namespace system command for left_chat_member messages, with a CamelCase class name
 */
class LeftChatMemberCommand extends SystemCommand
{
    /**
     * @var string
     */
    protected $name = '';

    /**
     * @var string
     */
    protected $usage = '/left_chat_member';

    /**
     * Command execute method
     *
     * @return ServerResponse
     */
    public function execute(): ServerResponse
    {
        return new ServerResponse(['ok' => true, 'result' => true, 'description' => static::class]);
    }
}

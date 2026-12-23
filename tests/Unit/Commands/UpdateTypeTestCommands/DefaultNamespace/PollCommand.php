<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Longman\TelegramBot\Commands\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;

/**
 * Test "/poll" command in the default namespace, named like the poll update and message type
 */
class PollCommand extends UserCommand
{
    /**
     * @var string
     */
    protected $name = 'poll';

    /**
     * @var string
     */
    protected $description = 'Dummy UserCommand of the default namespace, named like the poll type';

    /**
     * @var string
     */
    protected $usage = '/poll';

    /**
     * Command execute method
     *
     * @return mixed
     */
    public function execute(): ServerResponse
    {
        return new ServerResponse(['ok' => true, 'result' => true, 'description' => static::class]);
    }
}

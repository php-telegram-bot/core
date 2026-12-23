<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Dummy\UserCommands;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;

/**
 * Test "/counting" command, counting how often it is executed
 */
class CountingUserCommand extends UserCommand
{
    /**
     * @var int
     */
    public static $calls = 0;

    /**
     * @var string
     */
    protected $name = 'counting';

    /**
     * @var string
     */
    protected $description = 'Dummy UserCommand counting its executions';

    /**
     * @var string
     */
    protected $usage = '/counting';

    /**
     * Command execute method
     *
     * @return mixed
     */
    public function execute(): ServerResponse
    {
        self::$calls++;

        return new ServerResponse(['ok' => true, 'result' => true]);
    }
}

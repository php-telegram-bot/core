<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Dummy\AdminAccessCommands;

use Longman\TelegramBot\Commands\AdminCommand;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Request;

/**
 * Test "/record" admin command, which records the id of every user it runs for
 */
class RecordCommand extends AdminCommand
{
    /**
     * @var string
     */
    protected $name = 'record';

    /**
     * @var string
     */
    protected $description = 'Records who ran it';

    /**
     * @var string
     */
    protected $usage = '/record';

    /**
     * @var int[] Ids of the users this command ran for
     */
    public static $runs = [];

    /**
     * Command execute method
     *
     * @return ServerResponse
     */
    public function execute(): ServerResponse
    {
        self::$runs[] = $this->getMessage()->getFrom()->getId();

        return Request::emptyResponse();
    }
}

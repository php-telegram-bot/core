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
 * Default namespace, $name without underscores: answers /resolvedefaultname and /resolve_default_name
 */
class ResolveDefaultNameCommand extends UserCommand
{
    /**
     * @var string
     */
    protected $name = 'resolvedefaultname';

    /**
     * @var string
     */
    protected $usage = '/resolvedefaultname';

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

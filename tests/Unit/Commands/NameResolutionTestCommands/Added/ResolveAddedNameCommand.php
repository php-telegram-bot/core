<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Dummy\NameResolution;

use Longman\TelegramBot\Commands\UserCommand;
use Longman\TelegramBot\Entities\ServerResponse;

/**
 * Added with addCommandClass(): answers /resolveaddedname and /resolve_added_name
 */
class ResolveAddedNameCommand extends UserCommand
{
    /**
     * @var string
     */
    protected $name = 'resolveaddedname';

    /**
     * @var string
     */
    protected $usage = '/resolveaddedname';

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

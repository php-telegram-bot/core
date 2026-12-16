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
 * Custom namespace, $name without underscores: answers /resolvecustomname and /resolve_custom_name
 */
class ResolveCustomNameCommand extends UserCommand
{
    /**
     * @var string
     */
    protected $name = 'resolvecustomname';

    /**
     * @var string
     */
    protected $usage = '/resolvecustomname';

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

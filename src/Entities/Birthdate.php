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
 * Class Birthdate
 *
 * Describes the birthdate of a user.
 *
 * @link https://core.telegram.org/bots/api#birthdate
 *
 * @method int getDay()   Day of the user's birth; 1-31
 * @method int getMonth() Month of the user's birth; 1-12
 * @method int getYear()  Optional. Year of the user's birth
 */
class Birthdate extends Entity
{

}

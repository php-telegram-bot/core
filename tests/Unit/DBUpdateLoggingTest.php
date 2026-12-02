<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Longman\TelegramBot\Tests\Unit;

use Longman\TelegramBot\DB;
use PDO;

/**
 * @link            https://github.com/php-telegram-bot/core
 * @package         TelegramTest
 */
class DBUpdateLoggingTest extends TestCase
{
    protected function tearDown(): void
    {
        DB::enableUpdateLogging();
        TestHelpers::setStaticProperty(DB::class, 'pdo', null);
    }

    public function testUpdateLoggingIsEnabledByDefault(): void
    {
        self::assertTrue(DB::isUpdateLoggingEnabled());
    }

    public function testUpdateLoggingCanBeDisabledAndEnabled(): void
    {
        DB::disableUpdateLogging();
        self::assertFalse(DB::isUpdateLoggingEnabled());

        DB::enableUpdateLogging();
        self::assertTrue(DB::isUpdateLoggingEnabled());
    }

    public function testInsertRequestWritesNothingWhenUpdateLoggingIsDisabled(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::never())->method('prepare');
        TestHelpers::setStaticProperty(DB::class, 'pdo', $pdo);

        DB::disableUpdateLogging();

        self::assertFalse(DB::insertRequest(TestHelpers::getFakeUpdateObject()));
    }
}

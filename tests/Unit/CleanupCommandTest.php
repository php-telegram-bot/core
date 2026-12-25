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
use Longman\TelegramBot\Entities\Update;
use Longman\TelegramBot\Telegram;
use PDO;

/**
 * Tests of the /cleanup rule for updates that were stored without their content
 *
 * @package         CleanupCommandTest
 */
class CleanupCommandTest extends TestCase
{
    /**
     * @var array<string, string>
     */
    private array $credentials;

    private Telegram $telegram;

    protected function setUp(): void
    {
        $this->credentials = [
            'host'     => PHPUNIT_DB_HOST,
            'port'     => PHPUNIT_DB_PORT,
            'database' => PHPUNIT_DB_NAME,
            'user'     => PHPUNIT_DB_USER,
            'password' => PHPUNIT_DB_PASS,
        ];

        $this->telegram = new Telegram(self::$dummy_api_key, 'testbot');
        $this->telegram->enableMySql($this->credentials);
        $this->telegram->enableAdmin(1);
        $this->telegram->storeUpdateContent(false);

        TestHelpers::emptyDb($this->credentials);
    }

    protected function tearDown(): void
    {
        DB::setStoreUpdateContent(true);
        TestHelpers::emptyDb($this->credentials);
        TestHelpers::setStaticProperty(DB::class, 'pdo', null);
    }

    /**
     * The newest 10,000 update ids are kept and the older ones are removed.
     */
    public function testOnlyTheNewestUpdateIdsAreKept(): void
    {
        $this->insertUpdateIds(1, 9999);

        $this->cleanup(10000);
        self::assertCount(10000, $this->updateIds());

        $this->cleanup(10001);
        $update_ids = $this->updateIds();
        self::assertCount(10000, $update_ids);
        self::assertSame(2, $update_ids[0]);
        self::assertSame(10001, end($update_ids));
    }

    /**
     * A row that links to something is kept, whichever column holds the link.
     */
    public function testARowWithALinkIsKept(): void
    {
        $pdo     = DB::getPdo();
        $columns = $pdo->query('SHOW COLUMNS FROM `telegram_update`')->fetchAll(PDO::FETCH_COLUMN);
        $columns = array_values(array_diff($columns, ['id']));
        self::assertNotEmpty($columns);

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($columns as $i => $column) {
            $pdo->exec(sprintf('INSERT INTO `telegram_update` (`id`, `%s`) VALUES (%d, 1)', $column, $i + 1));
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $this->insertUpdateIds(100, 10100);
        $this->cleanup(10101);

        $kept = array_intersect_key($columns, array_flip(array_map(static fn(int $id): int => $id - 1, $this->updateIds())));
        self::assertSame($columns, $kept);
        self::assertNotContains(100, $this->updateIds());
    }

    /**
     * The update that runs the command is kept, even if its id is lower than the stored ones.
     */
    public function testTheCurrentUpdateIsKept(): void
    {
        $this->insertUpdateIds(100, 10100);

        $this->cleanup(50);

        $update_ids = $this->updateIds();
        self::assertSame([50, 101], array_slice($update_ids, 0, 2));
        self::assertCount(10001, $update_ids);
    }

    /**
     * Store a range of update ids without any content
     *
     * @param int $first
     * @param int $last
     */
    private function insertUpdateIds(int $first, int $last): void
    {
        DB::getPdo()->exec('INSERT INTO `telegram_update` (`id`) VALUES (' . implode('), (', range($first, $last)) . ')');
    }

    /**
     * Let the admin send /cleanup
     *
     * @param int $update_id
     */
    private function cleanup(int $update_id): void
    {
        $this->telegram->processUpdate(new Update([
            'update_id' => $update_id,
            'message'   => [
                'message_id' => 1,
                'date'       => time(),
                'from'       => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat'       => ['id' => 1, 'type' => 'private', 'first_name' => 'a'],
                'text'       => '/cleanup',
                'entities'   => [['type' => 'bot_command', 'offset' => 0, 'length' => 8]],
            ],
        ], 'testbot'));
    }

    /**
     * Ids of all stored updates, the oldest first
     *
     * @return int[]
     */
    private function updateIds(): array
    {
        return array_map('intval', DB::getPdo()->query('SELECT `id` FROM `telegram_update` ORDER BY `id`')->fetchAll(PDO::FETCH_COLUMN));
    }
}

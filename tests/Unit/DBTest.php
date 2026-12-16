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

/**
 * @link            https://github.com/php-telegram-bot/core
 * @package         TelegramTest
 */
class DBTest extends TestCase
{
    /**
     * @var array<string, string>
     */
    private array $credentials;

    protected function setUp(): void
    {
        $this->credentials = [
            'host'     => PHPUNIT_DB_HOST,
            'port'     => PHPUNIT_DB_PORT,
            'database' => PHPUNIT_DB_NAME,
            'user'     => PHPUNIT_DB_USER,
            'password' => PHPUNIT_DB_PASS,
        ];

        $telegram = new Telegram(self::$dummy_api_key, 'testbot');
        $telegram->enableMySql($this->credentials);

        TestHelpers::emptyDb($this->credentials);
    }

    /**
     * Leave neither rows nor the connection behind: the DB class is static, so a test class
     * that runs later would store its updates through a connection left open here.
     */
    protected function tearDown(): void
    {
        TestHelpers::emptyDb($this->credentials);
        TestHelpers::setStaticProperty(DB::class, 'pdo', null);
    }

    public function testInsertMessageReactionCountUpdateForChannelPost(): void
    {
        $update = new Update([
            'update_id'              => 1001,
            'message_reaction_count' => [
                'chat'       => ['id' => -1001234567890, 'type' => 'channel', 'title' => 'Channel'],
                'message_id' => 42,
                'date'       => time(),
                'reactions'  => [
                    ['type' => ['type' => 'emoji', 'emoji' => '👍'], 'total_count' => 3],
                ],
            ],
        ], 'testbot');

        self::assertTrue(DB::insertRequest($update));

        $row = DB::getPdo()->query('SELECT `chat_id`, `message_id`, `reactions` FROM `message_reaction_count`')->fetch();
        self::assertEquals(-1001234567890, $row['chat_id']);
        self::assertEquals(42, $row['message_id']);
        self::assertSame(
            [['type' => ['type' => 'emoji', 'emoji' => '👍'], 'total_count' => 3]],
            json_decode($row['reactions'], true)
        );

        $update_row = DB::getPdo()->query('SELECT `chat_id`, `message_reaction_count_id` FROM `telegram_update` WHERE `id` = 1001')->fetch();
        self::assertNotFalse($update_row, 'The update itself must be stored even when the message is unknown');
        self::assertEquals(-1001234567890, $update_row['chat_id']);
        self::assertNotNull($update_row['message_reaction_count_id']);
    }

    public function testInsertMessageReactionUpdateForUnknownMessage(): void
    {
        $update = new Update([
            'update_id'        => 1003,
            'message_reaction' => [
                'chat'         => ['id' => 222, 'type' => 'private', 'first_name' => 'First'],
                'message_id'   => 44,
                'user'         => ['id' => 111, 'is_bot' => false, 'first_name' => 'First'],
                'date'         => time(),
                'old_reaction' => [],
                'new_reaction' => [['type' => 'emoji', 'emoji' => '👍']],
            ],
        ], 'testbot');

        self::assertTrue(DB::insertRequest($update));

        $update_row = DB::getPdo()->query('SELECT `chat_id`, `message_reaction_id` FROM `telegram_update` WHERE `id` = 1003')->fetch();
        self::assertNotFalse($update_row, 'The update itself must be stored even when the message is unknown');
        self::assertEquals(222, $update_row['chat_id']);
        self::assertNotNull($update_row['message_reaction_id']);
    }

    public function testInsertCallbackQueryWithInaccessibleMessage(): void
    {
        $update = new Update([
            'update_id'      => 1002,
            'callback_query' => [
                'id'            => '5946640685727949871',
                'from'          => ['id' => 111, 'is_bot' => false, 'first_name' => 'First'],
                'message'       => [
                    'chat'       => ['id' => 222, 'type' => 'private', 'first_name' => 'First'],
                    'message_id' => 43,
                    'date'       => 0,
                ],
                'chat_instance' => '123',
                'data'          => 'data',
            ],
        ], 'testbot');

        self::assertTrue(DB::insertRequest($update));

        $row = DB::getPdo()->query('SELECT `user_id`, `chat_id`, `message_id` FROM `callback_query`')->fetch();
        self::assertEquals(111, $row['user_id']);
        self::assertEquals(222, $row['chat_id']);
        self::assertNull($row['message_id']);
    }

    /**
     * @dataProvider forgedCallbackQueryIdsProvider
     *
     * @param int|string $message_id
     * @param int|string $chat_id
     */
    public function testInsertCallbackQueryDoesNotRunForgedIdsAsSql($message_id, $chat_id): void
    {
        $update = new Update([
            'update_id'      => 1004,
            'callback_query' => [
                'id'            => '5946640685727949872',
                'from'          => ['id' => 111, 'is_bot' => false, 'first_name' => 'First'],
                'message'       => [
                    'chat'       => ['id' => $chat_id, 'type' => 'private', 'first_name' => 'First'],
                    'message_id' => $message_id,
                    'date'       => 0,
                ],
                'chat_instance' => '123',
                'data'          => 'data',
            ],
        ], 'testbot');

        DB::insertRequest($update);

        $first_name = DB::getPdo()->query('SELECT `first_name` FROM `user` WHERE `id` = 111')->fetchColumn();
        self::assertSame('First', $first_name, 'An id taken from the update must not run as SQL');
    }

    /**
     * A webhook request can carry any JSON value where Telegram sends an integer.
     *
     * @return array<string, array{0: int|string, 1: int|string}>
     */
    public function forgedCallbackQueryIdsProvider(): array
    {
        $statement = "UPDATE `user` SET `first_name` = 'injected' WHERE `id` = 111";

        return [
            'message id' => ['0; ' . $statement . '; SELECT 1 FROM DUAL WHERE 1 = 1', 222],
            'chat id'    => [43, '222; ' . $statement],
        ];
    }

    /**
     * The helper must empty a table whose rows another table references through a foreign key.
     */
    public function testEmptyDbClearsTablesThatReferenceAMessage(): void
    {
        $message = [
            'message_id' => 45,
            'from'       => ['id' => 111, 'is_bot' => false, 'first_name' => 'First'],
            'chat'       => ['id' => 222, 'type' => 'private', 'first_name' => 'First'],
            'date'       => time(),
            'text'       => 'text',
        ];

        self::assertTrue(DB::insertRequest(new Update(['update_id' => 1005, 'message' => $message], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update([
            'update_id'      => 1006,
            'edited_message' => $message + ['edit_date' => time()],
        ], 'testbot')));
        self::assertEquals(1, DB::getPdo()->query('SELECT COUNT(*) FROM `edited_message`')->fetchColumn());

        TestHelpers::emptyDb($this->credentials);

        foreach (['edited_message', 'message', 'chat', 'user'] as $table) {
            self::assertEquals(
                0,
                DB::getPdo()->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn(),
                'Rows left in ' . $table
            );
        }
    }

    /**
     * A test that has ended must leave neither its rows nor its connection to the tests after it.
     */
    public function testTearDownEmptiesTheDatabaseAndClosesTheConnection(): void
    {
        $update = new Update([
            'update_id' => 1007,
            'message'   => [
                'message_id' => 46,
                'from'       => ['id' => 111, 'is_bot' => false, 'first_name' => 'First'],
                'chat'       => ['id' => 222, 'type' => 'private', 'first_name' => 'First'],
                'date'       => time(),
                'text'       => 'text',
            ],
        ], 'testbot');
        self::assertTrue(DB::insertRequest($update));

        $this->tearDown();

        self::assertFalse(DB::isDbConnected(), 'The connection is still open');

        (new Telegram(self::$dummy_api_key, 'testbot'))->enableMySql($this->credentials);
        self::assertEquals(
            0,
            DB::getPdo()->query('SELECT COUNT(*) FROM `telegram_update`')->fetchColumn(),
            'Rows left in telegram_update'
        );
    }

    /**
     * A business connection is stored, and a later update of the same connection updates its row.
     */
    public function testInsertBusinessConnectionUpdate(): void
    {
        $connection = [
            'id'           => 'conn-1',
            'user'         => ['id' => 111, 'is_bot' => false, 'first_name' => 'Owner'],
            'user_chat_id' => 111,
            'date'         => time(),
            'can_reply'    => true,
            'is_enabled'   => true,
        ];

        self::assertTrue(DB::insertRequest(new Update(['update_id' => 2001, 'business_connection' => $connection], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update([
            'update_id'           => 2002,
            'business_connection' => ['is_enabled' => false] + $connection,
        ], 'testbot')));

        $rows = DB::getPdo()->query('SELECT `id`, `user_id`, `can_reply`, `is_enabled` FROM `business_connection`')->fetchAll();
        self::assertCount(1, $rows);
        self::assertSame('conn-1', $rows[0]['id']);
        self::assertEquals(111, $rows[0]['user_id']);
        self::assertEquals(1, $rows[0]['can_reply']);
        self::assertEquals(0, $rows[0]['is_enabled']);

        $update_ids = DB::getPdo()->query("SELECT `id` FROM `telegram_update` WHERE `business_connection_id` = 'conn-1' ORDER BY `id`")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertEquals([2001, 2002], $update_ids);
    }

    /**
     * A business message has its own table, so one whose chat and message identifiers equal
     * those of a message in the bot's own chat is stored next to it.
     */
    public function testInsertBusinessMessagesKeepsThemApartFromBotMessages(): void
    {
        $bot_message = [
            'message_id' => 5,
            'from'       => ['id' => 222, 'is_bot' => false, 'first_name' => 'Customer'],
            'chat'       => ['id' => 222, 'type' => 'private', 'first_name' => 'Customer'],
            'date'       => time(),
            'text'       => 'to the bot',
        ];
        $business_message = [
            'business_connection_id' => 'conn-1',
            'sender_business_bot'    => ['id' => 999, 'is_bot' => true, 'first_name' => 'Bot'],
            'from'                   => ['id' => 111, 'is_bot' => false, 'first_name' => 'Owner'],
            'is_from_offline'        => true,
            'text'                   => 'to the business',
        ] + $bot_message;

        self::assertTrue(DB::insertRequest(new Update(['update_id' => 2011, 'message' => $bot_message], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update(['update_id' => 2012, 'business_message' => $business_message], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update([
            'update_id'               => 2013,
            'edited_business_message' => ['edit_date' => time(), 'text' => 'edited'] + $business_message,
        ], 'testbot')));

        self::assertSame('to the bot', DB::getPdo()->query('SELECT `text` FROM `message` WHERE `chat_id` = 222 AND `id` = 5')->fetchColumn());

        $rows = DB::getPdo()->query('
            SELECT `id`, `business_connection_id`, `chat_id`, `message_id`, `user_id`, `sender_business_bot`, `is_from_offline`, `edit_date`, `text`, `message`
            FROM `business_message`
            ORDER BY `id`
        ')->fetchAll();
        self::assertCount(2, $rows);
        self::assertSame('conn-1', $rows[0]['business_connection_id']);
        self::assertEquals(222, $rows[0]['chat_id']);
        self::assertEquals(5, $rows[0]['message_id']);
        self::assertEquals(111, $rows[0]['user_id']);
        self::assertEquals(999, $rows[0]['sender_business_bot']);
        self::assertEquals(1, $rows[0]['is_from_offline']);
        self::assertNull($rows[0]['edit_date']);
        self::assertSame('to the business', $rows[0]['text']);
        self::assertSame('to the business', json_decode($rows[0]['message'], true)['text']);
        self::assertNotNull($rows[1]['edit_date']);
        self::assertSame('edited', $rows[1]['text']);

        $update_rows = DB::getPdo()->query('
            SELECT `id`, `chat_id`, `message_id`, `business_message_id`, `edited_business_message_id`
            FROM `telegram_update`
            ORDER BY `id`
        ')->fetchAll();
        self::assertCount(3, $update_rows);
        self::assertEquals(5, $update_rows[0]['message_id']);
        self::assertNull($update_rows[1]['message_id']);
        self::assertEquals(222, $update_rows[1]['chat_id']);
        self::assertEquals($rows[0]['id'], $update_rows[1]['business_message_id']);
        self::assertEquals($rows[1]['id'], $update_rows[2]['edited_business_message_id']);

        self::assertEquals(1, DB::getPdo()->query('SELECT COUNT(*) FROM `user` WHERE `id` = 999')->fetchColumn());
    }

    public function testInsertDeletedBusinessMessagesUpdate(): void
    {
        self::assertTrue(DB::insertRequest(new Update([
            'update_id'                 => 2021,
            'deleted_business_messages' => [
                'business_connection_id' => 'conn-1',
                'chat'                   => ['id' => 222, 'type' => 'private', 'first_name' => 'Customer'],
                'message_ids'            => [5, 6],
            ],
        ], 'testbot')));

        $row = DB::getPdo()->query('SELECT `id`, `business_connection_id`, `chat_id`, `message_ids` FROM `deleted_business_messages`')->fetch();
        self::assertSame('conn-1', $row['business_connection_id']);
        self::assertEquals(222, $row['chat_id']);
        self::assertSame([5, 6], json_decode($row['message_ids'], true));

        $update_row = DB::getPdo()->query('SELECT `chat_id`, `deleted_business_messages_id` FROM `telegram_update` WHERE `id` = 2021')->fetch();
        self::assertEquals(222, $update_row['chat_id']);
        self::assertEquals($row['id'], $update_row['deleted_business_messages_id']);
    }

    /**
     * A chat of a business account is not a chat of the bot, though it has the identifier that the
     * same person's chat with the bot would have. It must not show up among the bot's chats.
     */
    public function testBusinessChatsAreNotStoredAsChatsOfTheBot(): void
    {
        $bot_user = ['id' => 222, 'is_bot' => false, 'first_name' => 'BotUser'];
        self::assertTrue(DB::insertRequest(new Update([
            'update_id' => 2031,
            'message'   => [
                'message_id' => 1,
                'from'       => $bot_user,
                'chat'       => ['type' => 'private'] + $bot_user,
                'date'       => time(),
                'text'       => '/start',
            ],
        ], 'testbot')));
        $bot_chat_updated_at = DB::getPdo()->query('SELECT `updated_at` FROM `chat` WHERE `id` = 222')->fetchColumn();

        // A customer of the business who never wrote to the bot, and one who is a user of the bot as well.
        $business_message = static fn (int $customer_id): array => [
            'business_connection_id' => 'conn-1',
            'message_id'             => 7,
            'from'                   => ['id' => $customer_id, 'is_bot' => false, 'first_name' => 'Customer'],
            'chat'                   => ['id' => $customer_id, 'type' => 'private', 'first_name' => 'Customer'],
            'date'                   => time() + 3600,
            'text'                   => 'to the business',
        ];
        self::assertTrue(DB::insertRequest(new Update(['update_id' => 2032, 'business_message' => $business_message(333)], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update(['update_id' => 2033, 'business_message' => $business_message(222)], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update([
            'update_id'               => 2034,
            'edited_business_message' => ['edit_date' => time() + 3600] + $business_message(333),
        ], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update([
            'update_id'                 => 2035,
            'deleted_business_messages' => [
                'business_connection_id' => 'conn-1',
                'chat'                   => ['id' => 444, 'type' => 'private', 'first_name' => 'Other customer'],
                'message_ids'            => [7],
            ],
        ], 'testbot')));

        // The bot's chat list holds its one own chat, which the business message of the same person left untouched.
        self::assertEquals([222], DB::getPdo()->query('SELECT `id` FROM `chat` ORDER BY `id`')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame($bot_chat_updated_at, DB::getPdo()->query('SELECT `updated_at` FROM `chat` WHERE `id` = 222')->fetchColumn());
        self::assertEquals([222], array_column(DB::selectChats([]), 'chat_id'));
        self::assertEquals(0, DB::getPdo()->query('SELECT COUNT(*) FROM `user_chat` WHERE `chat_id` IN (333, 444)')->fetchColumn());

        // Nothing of the business chats is lost: the rows are there, and the chat is in the stored message.
        $rows = DB::getPdo()->query('SELECT `chat_id`, `message` FROM `business_message` ORDER BY `id`')->fetchAll();
        self::assertEquals([333, 222, 333], array_column($rows, 'chat_id'));
        self::assertSame('Customer', json_decode($rows[0]['message'], true)['chat']['first_name']);
        self::assertEquals(444, DB::getPdo()->query('SELECT `chat_id` FROM `deleted_business_messages`')->fetchColumn());
        self::assertEquals(
            [222, 333, 222, 333, 444],
            DB::getPdo()->query('SELECT `chat_id` FROM `telegram_update` ORDER BY `id`')->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    /**
     * Telegram has sent the object rights in place of the field can_reply since Bot API 9.0.
     */
    public function testInsertBusinessConnectionReadsCanReplyFromRights(): void
    {
        $connection = [
            'user'         => ['id' => 111, 'is_bot' => false, 'first_name' => 'Owner'],
            'user_chat_id' => 111,
            'date'         => time(),
            'is_enabled'   => true,
        ];

        self::assertTrue(DB::insertRequest(new Update([
            'update_id'           => 2041,
            'business_connection' => ['id' => 'conn-rights', 'rights' => ['can_reply' => true, 'can_read_messages' => true]] + $connection,
        ], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update([
            'update_id'           => 2042,
            'business_connection' => ['id' => 'conn-no-reply', 'rights' => ['can_read_messages' => true]] + $connection,
        ], 'testbot')));

        self::assertEquals(
            ['conn-no-reply' => 0, 'conn-rights' => 1],
            DB::getPdo()->query('SELECT `id`, `can_reply` FROM `business_connection` ORDER BY `id`')->fetchAll(\PDO::FETCH_KEY_PAIR)
        );
    }

    /**
     * Business connection identifiers are case-sensitive, so two that differ only by case are two connections.
     */
    public function testBusinessConnectionIdsAreCaseSensitive(): void
    {
        $connection = static fn (string $id, int $user_id): array => [
            'id'           => $id,
            'user'         => ['id' => $user_id, 'is_bot' => false, 'first_name' => 'Owner'],
            'user_chat_id' => $user_id,
            'date'         => time(),
            'can_reply'    => true,
            'is_enabled'   => true,
        ];

        self::assertTrue(DB::insertRequest(new Update(['update_id' => 2051, 'business_connection' => $connection('kRBHoIZx', 111)], 'testbot')));
        self::assertTrue(DB::insertRequest(new Update(['update_id' => 2052, 'business_connection' => $connection('KRBHOIZX', 112)], 'testbot')));

        self::assertEquals(
            ['KRBHOIZX' => 112, 'kRBHoIZx' => 111],
            DB::getPdo()->query('SELECT `id`, `user_id` FROM `business_connection` ORDER BY `id`')->fetchAll(\PDO::FETCH_KEY_PAIR)
        );
        self::assertEquals(
            [2052],
            DB::getPdo()->query("SELECT `id` FROM `telegram_update` WHERE `business_connection_id` = 'KRBHOIZX'")->fetchAll(\PDO::FETCH_COLUMN)
        );
    }
}

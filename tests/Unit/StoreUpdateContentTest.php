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

use Dummy\UserCommands\CountingUserCommand;
use Longman\TelegramBot\Conversation;
use Longman\TelegramBot\DB;
use Longman\TelegramBot\Entities\Update;
use Longman\TelegramBot\Telegram;
use PDO;

/**
 * The content of an update can be left out of the database, its sender, chat and id kept
 *
 * @link            https://github.com/php-telegram-bot/core/issues/1484
 * @package         StoreUpdateContentTest
 */
class StoreUpdateContentTest extends TestCase
{
    /**
     * The tables that still hold a row with the content left out
     *
     * @var string[]
     */
    private const KEPT_TABLES = ['user', 'chat', 'user_chat', 'telegram_update'];

    /**
     * @var array<string, string>
     */
    private array $credentials;

    protected function setUp(): void
    {
        require_once __DIR__ . '/Commands/CustomTestCommands/CountingUserCommand.php';
        CountingUserCommand::$calls = 0;

        $this->credentials = [
            'host'     => PHPUNIT_DB_HOST,
            'port'     => PHPUNIT_DB_PORT,
            'database' => PHPUNIT_DB_NAME,
            'user'     => PHPUNIT_DB_USER,
            'password' => PHPUNIT_DB_PASS,
        ];

        $this->telegram();
        TestHelpers::emptyDb($this->credentials);
    }

    protected function tearDown(): void
    {
        DB::setStoreUpdateContent(true);
        TestHelpers::emptyDb($this->credentials);
        TestHelpers::setStaticProperty(DB::class, 'pdo', null);
    }

    /**
     * Without the switch, an update stores its content as it always did.
     */
    public function testUpdateContentIsStoredByDefault(): void
    {
        $telegram = $this->telegram();
        $telegram->processUpdate($this->messageUpdate(6001, '/counting'));

        self::assertSame(1, $this->rowCount('message'));
    }

    /**
     * With the switch on, only the sender, the chat, their link and the update id are stored.
     */
    public function testTheContentOfAnUpdateIsLeftOut(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate($this->messageUpdate(6002));

        foreach (array_diff($this->tables(), self::KEPT_TABLES) as $table) {
            self::assertSame(0, $this->rowCount($table), 'Table ' . $table . ' must stay empty');
        }

        self::assertSame(1, $this->rowCount('user'));
        self::assertSame(1, $this->rowCount('chat'));
        self::assertSame(1, $this->rowCount('user_chat'));
        self::assertSame(1, $this->rowCount('telegram_update'));
    }

    /**
     * The row of the update holds its id and links to nothing else.
     */
    public function testTheUpdateRowHoldsNothingButItsId(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate($this->messageUpdate(6003));

        $row = DB::getPdo()->query('SELECT * FROM `telegram_update` WHERE `id` = 6003')->fetch(PDO::FETCH_ASSOC);
        self::assertNotFalse($row);
        self::assertSame(6003, (int) $row['id']);

        foreach (array_diff(array_keys($row), ['id']) as $column) {
            self::assertNull($row[$column], 'Column ' . $column . ' must be empty');
        }
    }

    /**
     * An update that is not a message leaves no row of its own either.
     */
    public function testAnotherUpdateTypeLeavesNoRow(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate($this->callbackQueryUpdate(6004));

        foreach (array_diff($this->tables(), self::KEPT_TABLES) as $table) {
            self::assertSame(0, $this->rowCount($table), 'Table ' . $table . ' must stay empty');
        }

        self::assertSame(1, $this->rowCount('user'));
        self::assertSame(1, $this->rowCount('chat'));
    }

    /**
     * A callback query from an inline-mode message carries no message and must not fail.
     */
    public function testACallbackQueryWithoutAMessageStoresNoChat(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate(new Update([
            'update_id'      => 6009,
            'callback_query' => [
                'id'                => '4383',
                'from'              => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat_instance'     => '1',
                'data'              => 'data',
                'inline_message_id' => '1234',
            ],
        ], 'testbot'));

        self::assertSame(1, $this->rowCount('user'));
        self::assertSame(0, $this->rowCount('chat'));
        self::assertSame(0, $this->rowCount('user_chat'));
    }

    /**
     * The chat of a business message belongs to the business account and is not stored.
     */
    public function testABusinessMessageStoresTheUserWithoutTheChat(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate(new Update([
            'update_id'        => 6010,
            'business_message' => [
                'business_connection_id' => '42',
                'message_id'             => 1,
                'date'                   => 1700000000,
                'from'                   => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat'                   => ['id' => 1, 'type' => 'private', 'first_name' => 'a'],
                'text'                   => 'hello',
            ],
        ], 'testbot'));

        self::assertSame(1, $this->rowCount('user'));
        self::assertSame(0, $this->rowCount('chat'));
        self::assertSame(0, $this->rowCount('user_chat'));
    }

    /**
     * A shipping query stores its sender, as the full path does.
     */
    public function testAShippingQueryStoresTheUser(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate(new Update([
            'update_id'      => 6011,
            'shipping_query' => [
                'id'              => '42',
                'from'            => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'invoice_payload' => 'payload',
                'shipping_address' => [
                    'country_code' => 'DE',
                    'state'        => 'state',
                    'city'         => 'city',
                    'street_line1' => 'street 1',
                    'street_line2' => 'street 2',
                    'post_code'    => '12345',
                ],
            ],
        ], 'testbot'));

        self::assertSame(1, $this->rowCount('user'));
        self::assertSame(0, $this->rowCount('chat'));
    }

    /**
     * A chat boost stores its chat, as the full path does.
     */
    public function testAChatBoostStoresTheChat(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate(new Update([
            'update_id'  => 6012,
            'chat_boost' => [
                'chat'  => ['id' => 1, 'type' => 'channel', 'title' => 'c'],
                'boost' => [
                    'boost_id'     => '1',
                    'add_date'     => 1700000000,
                    'expiration_date' => 1700000000,
                    'source'       => ['source' => 'premium'],
                ],
            ],
        ], 'testbot'));

        self::assertSame(1, $this->rowCount('chat'));
        self::assertSame(0, $this->rowCount('user'));
    }

    /**
     * The polling offset comes from the newest row of `telegram_update`, so the id is kept.
     */
    public function testTheUpdateIdIsKeptForThePollingOffset(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate($this->messageUpdate(6005));
        $telegram->processUpdate($this->messageUpdate(6006));

        $rows = DB::selectTelegramUpdate(1);
        self::assertCount(1, $rows);
        self::assertSame(6006, (int) $rows[0]['id']);
    }

    /**
     * The duplicate check reads the same row, so a repeated update is still handled once.
     */
    public function testADuplicateUpdateIsStillDropped(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);
        $telegram->addCommandClass(CountingUserCommand::class);

        $telegram->processUpdate($this->messageUpdate(6007, '/counting'));
        $telegram->processUpdate($this->messageUpdate(6007, '/counting'));

        self::assertSame(1, CountingUserCommand::$calls);
    }

    /**
     * A conversation starts for a user and chat stored by the switch.
     */
    public function testAConversationStartsWithTheSwitchOn(): void
    {
        $telegram = $this->telegram();
        $telegram->storeUpdateContent(false);

        $telegram->processUpdate($this->messageUpdate(6008));

        // The constructor starts the conversation, and its insert fails on the foreign keys of
        // conversation.user_id and conversation.chat_id when the user and chat were not stored.
        $conversation = new Conversation(1, 1, 'test');
        self::assertTrue($conversation->exists());
        self::assertSame(1, $this->rowCount('conversation'));
    }

    /**
     * A bot with a database connection and nothing else
     */
    private function telegram(): Telegram
    {
        $telegram = new Telegram(self::$dummy_api_key, 'testbot');
        $telegram->enableMySql($this->credentials);

        return $telegram;
    }

    /**
     * Number of rows in one table of the test database
     *
     * @param string $table
     *
     * @return int
     */
    private function rowCount(string $table): int
    {
        return (int) DB::getPdo()->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    }

    /**
     * Every table of the test database
     *
     * @return string[]
     */
    private function tables(): array
    {
        return DB::getPdo()->query("
            SELECT `TABLE_NAME`
            FROM `information_schema`.`TABLES`
            WHERE `TABLE_SCHEMA` = DATABASE()
              AND `TABLE_TYPE` = 'BASE TABLE'
        ")->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * A private message update
     *
     * @param int    $update_id
     * @param string $text
     *
     * @return Update
     */
    private function messageUpdate(int $update_id, string $text = 'hello'): Update
    {
        $entities = $text === 'hello' ? [] : [['type' => 'bot_command', 'offset' => 0, 'length' => strlen($text)]];

        return new Update([
            'update_id' => $update_id,
            'message'   => [
                'message_id' => 1,
                'date'       => 1700000000,
                'from'       => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat'       => ['id' => 1, 'type' => 'private', 'first_name' => 'a'],
                'text'       => $text,
                'entities'   => $entities,
            ],
        ], 'testbot');
    }

    /**
     * A callback query update
     *
     * @param int $update_id
     *
     * @return Update
     */
    private function callbackQueryUpdate(int $update_id): Update
    {
        return new Update([
            'update_id'      => $update_id,
            'callback_query' => [
                'id'      => '4382',
                'from'    => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat_instance' => '1',
                'data'          => 'data',
                'message'       => [
                    'message_id' => 2,
                    'date'       => 1700000000,
                    'chat'       => ['id' => 1, 'type' => 'private', 'first_name' => 'a'],
                    'text'       => 'message',
                ],
            ],
        ], 'testbot');
    }
}

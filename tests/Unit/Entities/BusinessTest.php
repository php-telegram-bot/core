<?php

/**
 * This file is part of the TelegramBot package.
 *
 * (c) Avtandil Kikabidze aka LONGMAN <akalongman@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Longman\TelegramBot\Tests\Unit\Entities;

use Longman\TelegramBot\Entities\Birthdate;
use Longman\TelegramBot\Entities\BusinessConnection;
use Longman\TelegramBot\Entities\BusinessIntro;
use Longman\TelegramBot\Entities\BusinessLocation;
use Longman\TelegramBot\Entities\BusinessMessagesDeleted;
use Longman\TelegramBot\Entities\BusinessOpeningHours;
use Longman\TelegramBot\Entities\BusinessOpeningHoursInterval;
use Longman\TelegramBot\Entities\Chat;
use Longman\TelegramBot\Entities\EditedMessage;
use Longman\TelegramBot\Entities\Location;
use Longman\TelegramBot\Entities\Message;
use Longman\TelegramBot\Entities\PhotoSize;
use Longman\TelegramBot\Entities\ServerResponse;
use Longman\TelegramBot\Entities\SharedUser;
use Longman\TelegramBot\Entities\Sticker;
use Longman\TelegramBot\Entities\Update;
use Longman\TelegramBot\Entities\User;
use Longman\TelegramBot\Entities\UsersShared;
use Longman\TelegramBot\Request;
use Longman\TelegramBot\Telegram;
use Longman\TelegramBot\Tests\Unit\TestCase;
use Longman\TelegramBot\Tests\Unit\TestHelpers;

/**
 * Bot API 7.2: business accounts, shared users and chats.
 *
 * @link    https://github.com/php-telegram-bot/core
 * @package TelegramTest
 */
class BusinessTest extends TestCase
{
    protected function tearDown(): void
    {
        TestHelpers::setStaticProperty(Request::class, 'current_action', '');
    }

    /**
     * Bot API 9.0 replaced can_reply with the object rights: the getter reads whichever the connection carries.
     */
    public function testCanReplyIsReadFromRightsWhenTheFieldIsAbsent(): void
    {
        $connection = ['id' => 'conn-1', 'user_chat_id' => 111, 'date' => 1711843200, 'is_enabled' => true];

        self::assertTrue((new BusinessConnection(['can_reply' => true] + $connection))->getCanReply());
        self::assertFalse((new BusinessConnection(['can_reply' => false] + $connection))->getCanReply());
        self::assertTrue((new BusinessConnection(['rights' => ['can_reply' => true]] + $connection))->getCanReply());
        // A right that is not listed is not granted.
        self::assertFalse((new BusinessConnection(['rights' => ['can_read_messages' => true]] + $connection))->getCanReply());
        self::assertFalse((new BusinessConnection(['rights' => []] + $connection))->getCanReply());
        self::assertNull((new BusinessConnection($connection))->getCanReply());
    }

    /**
     * Each new update type is detected and hydrated into its entity.
     */
    public function testBusinessUpdateTypes(): void
    {
        $connection = new Update([
            'update_id'           => 1,
            'business_connection' => [
                'id'           => 'conn-1',
                'user'         => ['id' => 111, 'is_bot' => false, 'first_name' => 'Owner'],
                'user_chat_id' => 111,
                'date'         => 1711843200,
                'can_reply'    => true,
                'is_enabled'   => true,
            ],
        ], 'testbot');
        self::assertSame(Update::TYPE_BUSINESS_CONNECTION, $connection->getUpdateType());
        $business_connection = $connection->getBusinessConnection();
        self::assertInstanceOf(BusinessConnection::class, $business_connection);
        self::assertInstanceOf(BusinessConnection::class, $connection->getUpdateContent());
        self::assertInstanceOf(User::class, $business_connection->getUser());
        self::assertSame('conn-1', $business_connection->getId());
        self::assertTrue($business_connection->getCanReply());

        $message = [
            'message_id'             => 5,
            'business_connection_id' => 'conn-1',
            'from'                   => ['id' => 111, 'is_bot' => false, 'first_name' => 'Owner'],
            'sender_business_bot'    => ['id' => 999, 'is_bot' => true, 'first_name' => 'Bot'],
            'chat'                   => ['id' => 222, 'type' => 'private', 'first_name' => 'Customer'],
            'date'                   => 1711843200,
            'is_from_offline'        => true,
            'text'                   => 'We are closed',
        ];

        $business_message = new Update(['update_id' => 2, 'business_message' => $message], 'testbot');
        self::assertSame(Update::TYPE_BUSINESS_MESSAGE, $business_message->getUpdateType());
        $content = $business_message->getBusinessMessage();
        self::assertInstanceOf(Message::class, $content);
        self::assertSame('conn-1', $content->getBusinessConnectionId());
        self::assertInstanceOf(User::class, $content->getSenderBusinessBot());
        self::assertSame(999, $content->getSenderBusinessBot()->getId());
        self::assertTrue($content->getIsFromOffline());

        $edited = new Update([
            'update_id'               => 3,
            'edited_business_message' => $message + ['edit_date' => 1711843300],
        ], 'testbot');
        self::assertSame(Update::TYPE_EDITED_BUSINESS_MESSAGE, $edited->getUpdateType());
        self::assertInstanceOf(EditedMessage::class, $edited->getEditedBusinessMessage());

        $deleted = new Update([
            'update_id'                 => 4,
            'deleted_business_messages' => [
                'business_connection_id' => 'conn-1',
                'chat'                   => ['id' => 222, 'type' => 'private', 'first_name' => 'Customer'],
                'message_ids'            => [5, 6],
            ],
        ], 'testbot');
        self::assertSame(Update::TYPE_DELETED_BUSINESS_MESSAGES, $deleted->getUpdateType());
        $deleted_messages = $deleted->getDeletedBusinessMessages();
        self::assertInstanceOf(BusinessMessagesDeleted::class, $deleted_messages);
        self::assertInstanceOf(Chat::class, $deleted_messages->getChat());
        self::assertSame([5, 6], $deleted_messages->getMessageIds());
    }

    public function testNewUpdateTypesAreListed(): void
    {
        $types = Update::getUpdateTypes();

        self::assertContains('business_connection', $types);
        self::assertContains('business_message', $types);
        self::assertContains('edited_business_message', $types);
        self::assertContains('deleted_business_messages', $types);
    }

    /**
     * The business fields that getChat returns are hydrated.
     */
    public function testChatBusinessFields(): void
    {
        $chat = new Chat([
            'id'                     => 222,
            'type'                   => 'private',
            'first_name'             => 'Owner',
            'birthdate'              => ['day' => 31, 'month' => 3],
            'personal_chat'          => ['id' => -100123, 'type' => 'channel', 'title' => 'Personal'],
            'business_intro'         => [
                'title'   => 'Hello',
                'message' => 'Welcome',
                'sticker' => [
                    'file_id'        => 'sticker-file',
                    'file_unique_id' => 'sticker-unique',
                    'type'           => 'regular',
                    'width'          => 512,
                    'height'         => 512,
                    'is_animated'    => false,
                    'is_video'       => false,
                ],
            ],
            'business_location'      => [
                'address'  => 'Main street 1',
                'location' => ['latitude' => 41.7, 'longitude' => 44.8],
            ],
            'business_opening_hours' => [
                'time_zone_name' => 'Asia/Tbilisi',
                'opening_hours'  => [
                    ['opening_minute' => 540, 'closing_minute' => 1080],
                    ['opening_minute' => 1980, 'closing_minute' => 2520],
                ],
            ],
        ]);

        self::assertInstanceOf(Birthdate::class, $chat->getBirthdate());
        self::assertSame(31, $chat->getBirthdate()->getDay());
        self::assertNull($chat->getBirthdate()->getYear());

        self::assertInstanceOf(Chat::class, $chat->getPersonalChat());
        self::assertSame(-100123, $chat->getPersonalChat()->getId());

        self::assertInstanceOf(BusinessIntro::class, $chat->getBusinessIntro());
        self::assertInstanceOf(Sticker::class, $chat->getBusinessIntro()->getSticker());

        self::assertInstanceOf(BusinessLocation::class, $chat->getBusinessLocation());
        self::assertInstanceOf(Location::class, $chat->getBusinessLocation()->getLocation());

        $opening_hours = $chat->getBusinessOpeningHours();
        self::assertInstanceOf(BusinessOpeningHours::class, $opening_hours);
        self::assertSame('Asia/Tbilisi', $opening_hours->getTimeZoneName());
        self::assertCount(2, $opening_hours->getOpeningHours());
        self::assertInstanceOf(BusinessOpeningHoursInterval::class, $opening_hours->getOpeningHours()[1]);
        self::assertSame(2520, $opening_hours->getOpeningHours()[1]->getClosingMinute());
    }

    /**
     * users_shared carries SharedUser objects and chat_shared carries the chat's photo.
     */
    public function testSharedUsersAndChat(): void
    {
        $photo = [['file_id' => 'photo-file', 'file_unique_id' => 'photo-unique', 'width' => 160, 'height' => 160]];

        $message = new Message([
            'message_id'   => 7,
            'chat'         => ['id' => 222, 'type' => 'private'],
            'date'         => 1711843200,
            'users_shared' => [
                'request_id' => 1,
                'users'      => [
                    ['user_id' => 333, 'first_name' => 'Shared', 'username' => 'shared', 'photo' => $photo],
                ],
            ],
        ], 'testbot');

        $users = $message->getUsersShared()->getUsers();
        self::assertCount(1, $users);
        self::assertInstanceOf(SharedUser::class, $users[0]);
        self::assertSame(333, $users[0]->getUserId());
        self::assertSame('shared', $users[0]->getUsername());
        self::assertInstanceOf(PhotoSize::class, $users[0]->getPhoto()[0]);
        self::assertSame([333], $message->getUsersShared()->getUserIds());
        self::assertSame([1, 2], (new UsersShared(['request_id' => 1, 'user_ids' => [1, 2]]))->getUserIds());

        $message = new Message([
            'message_id'  => 8,
            'chat'        => ['id' => 222, 'type' => 'private'],
            'date'        => 1711843200,
            'chat_shared' => [
                'request_id' => 2,
                'chat_id'    => -100456,
                'title'      => 'Shared chat',
                'photo'      => $photo,
            ],
        ], 'testbot');

        $chat_shared = $message->getChatShared();
        self::assertSame('Shared chat', $chat_shared->getTitle());
        self::assertInstanceOf(PhotoSize::class, $chat_shared->getPhoto()[0]);
    }

    public function testGetBusinessConnectionResult(): void
    {
        TestHelpers::setStaticProperty(Request::class, 'current_action', 'getBusinessConnection');

        $response = new ServerResponse([
            'ok'     => true,
            'result' => [
                'id'           => 'conn-1',
                'user'         => ['id' => 111, 'is_bot' => false, 'first_name' => 'Owner'],
                'user_chat_id' => 111,
                'date'         => 1711843200,
                'can_reply'    => false,
                'is_enabled'   => true,
            ],
        ], 'testbot');

        self::assertInstanceOf(BusinessConnection::class, $response->getResult());
        self::assertSame('conn-1', $response->getResult()->getId());
    }

    public function testNewMethodsAreAccepted(): void
    {
        new Telegram(self::$dummy_api_key, 'testbot');

        self::assertTrue(Request::getBusinessConnection(['business_connection_id' => 'conn-1'])->isOk());
        self::assertTrue(Request::replaceStickerInSet([
            'user_id'     => 111,
            'name'        => 'set_by_testbot',
            'old_sticker' => 'old-file',
            'sticker'     => ['sticker' => 'new-file', 'format' => 'static', 'emoji_list' => ['🙂']],
        ])->isOk());
    }
}

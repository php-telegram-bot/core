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

use Dummy\NameResolution\AddedTypes\ContactCommand;
use Dummy\NameResolution\Conflicts\StaleCopyCommand;
use Dummy\NameResolution\Conflicts\TakenCommand;
use Dummy\NameResolution\NewchatmembersCommand;
use Dummy\NameResolution\ResolveAddedNameCommand;
use Dummy\NameResolution\ResolveCustomNameCommand;
use Dummy\NameResolution\ResolveNoNameCommand;
use Dummy\NameResolution\SameFile\Admin\RoleCommand as AdminRoleCommand;
use Dummy\NameResolution\SameFile\User\RoleCommand as UserRoleCommand;
use Dummy\NameResolution\Twin\ResolveNoNameCommand as AddedTwinCommand;
use Dummy\NameResolution\Types\ChatMemberCommand;
use Dummy\NameResolution\Types\LeftChatMemberCommand;
use Dummy\NameResolution\Types\LocationCommand;
use Dummy\NameResolution\Types\PinHandlerCommand;
use Dummy\NameResolution\Types\ShareVenueCommand;
use Longman\TelegramBot\Commands\SystemCommands\ChatJoinRequestCommand;
use Longman\TelegramBot\Commands\SystemCommands\VideoChatEndedCommand;
use Longman\TelegramBot\Commands\UserCommands\ResolveDefaultNameCommand;
use Longman\TelegramBot\Commands\UserCommands\ResolveOtherNameCommand;
use Longman\TelegramBot\Entities\Update;
use Longman\TelegramBot\Telegram;

/**
 * A command answers its $name property and the alias built from its class name,
 * whatever its namespace and however it was loaded.
 *
 * @link            https://github.com/php-telegram-bot/core/issues/1508
 * @package         CommandNameResolutionTest
 */
class CommandNameResolutionTest extends TestCase
{
    /**
     * @var string Directory of the test command classes
     */
    private const COMMANDS_DIR = __DIR__ . '/Commands/NameResolutionTestCommands';

    /**
     * @var Telegram
     */
    private $telegram;

    protected function setUp(): void
    {
        require_once self::COMMANDS_DIR . '/Added/ResolveAddedNameCommand.php';

        $this->telegram = new Telegram(self::$dummy_api_key, 'testbot');
        $this->telegram->addCommandsPaths([
            self::COMMANDS_DIR . '/DefaultNamespace',
            self::COMMANDS_DIR . '/CustomNamespace',
        ]);
        $this->telegram->addCommandClass(ResolveAddedNameCommand::class);
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public function commandNameProvider(): array
    {
        return [
            'default namespace, $name'              => ['resolvedefaultname', ResolveDefaultNameCommand::class],
            'default namespace, class alias'        => ['resolve_default_name', ResolveDefaultNameCommand::class],
            'default namespace, other $name'        => ['resolveother', ResolveOtherNameCommand::class],
            'default namespace, other class alias'  => ['resolve_other_name', ResolveOtherNameCommand::class],
            'default namespace, case-folded class'  => ['resolveothername', null],
            'custom namespace, $name'               => ['resolvecustomname', ResolveCustomNameCommand::class],
            'custom namespace, class alias'         => ['resolve_custom_name', ResolveCustomNameCommand::class],
            'custom namespace, no $name'            => ['resolve_no_name', ResolveNoNameCommand::class],
            'custom namespace, no $name, folded'    => ['resolvenoname', null],
            'addCommandClass(), $name'              => ['resolveaddedname', ResolveAddedNameCommand::class],
            'addCommandClass(), class alias'        => ['resolve_added_name', ResolveAddedNameCommand::class],
            'mixed case is lowercased'              => ['ResolveCustomName', ResolveCustomNameCommand::class],
        ];
    }

    /**
     * @dataProvider commandNameProvider
     */
    public function testCommandNameResolvesToTheSameClassEverywhere(string $command, ?string $expected_class): void
    {
        $command_obj = $this->telegram->getCommandsList()[mb_strtolower($command)]
            ?? $this->telegram->getCommandObject($command);

        self::assertSame($expected_class, $command_obj ? get_class($command_obj) : null);
    }

    /**
     * @dataProvider commandNameProvider
     */
    public function testCommandNameExecutesTheSameClassFromAMessage(string $command, ?string $expected_class): void
    {
        $response = $this->telegram->processUpdate($this->messageUpdate(['text' => '/' . $command]));

        // An unknown command falls through to the generic command, which returns an empty response.
        self::assertSame($expected_class, $response->getDescription());
    }

    public function testCommandsListHoldsEveryCommandOnceUnderItsClassName(): void
    {
        $commands = $this->telegram->getCommandsList();

        self::assertInstanceOf(ResolveOtherNameCommand::class, $commands['resolve_other_name']);
        self::assertArrayNotHasKey('resolveother', $commands);
        self::assertArrayNotHasKey('resolveothername', $commands);
        self::assertCount(count($commands), array_unique(array_map('spl_object_id', $commands)));
    }

    public function testMessageTypeReachesASystemCommandInACustomNamespace(): void
    {
        $response = $this->telegram->processUpdate($this->messageUpdate([
            'new_chat_members' => [['id' => 2, 'is_bot' => false, 'first_name' => 'b']],
        ]));

        self::assertSame(NewchatmembersCommand::class, $response->getDescription());
    }

    /**
     * @return array<string, array{array}>
     */
    public function userCommandMessageTypeProvider(): array
    {
        return [
            'class name is the type' => [['location' => ['latitude' => 1.0, 'longitude' => 2.0]]],
            'text of any message'    => [['text' => 'not a command']],
            '$name is the type'      => [['venue' => [
                'location' => ['latitude' => 1.0, 'longitude' => 2.0],
                'title'    => 't',
                'address'  => 'a',
            ]]],
        ];
    }

    /**
     * @dataProvider userCommandMessageTypeProvider
     */
    public function testMessageTypeDoesNotRunAUserCommandOfThatName(array $fields): void
    {
        $telegram = $this->telegramWithPaths(['MessageTypes']);

        $response = $telegram->processUpdate($this->messageUpdate($fields));

        // The generic message command returns an empty response.
        self::assertNull($response->getDescription());
    }

    public function testUserCommandWithTheNameOfAMessageTypeStillAnswersItsCommand(): void
    {
        $telegram = $this->telegramWithPaths(['MessageTypes']);

        $response = $telegram->processUpdate($this->messageUpdate(['text' => '/location']));
        self::assertSame(LocationCommand::class, $response->getDescription());

        $response = $telegram->processUpdate($this->messageUpdate(['text' => '/venue']));
        self::assertSame(ShareVenueCommand::class, $response->getDescription());
    }

    /**
     * @return array<string, array{string, array, string}>
     */
    public function systemCommandTypeProvider(): array
    {
        $user = ['id' => 2, 'is_bot' => false, 'first_name' => 'b'];
        $chat = ['id' => 1, 'type' => 'group'];

        return [
            'message type, custom namespace, CamelCase class' => [
                'message',
                ['left_chat_member' => $user],
                LeftChatMemberCommand::class,
            ],
            'message type, custom namespace, $name'           => [
                'message',
                ['pinned_message' => ['message_id' => 2, 'date' => 1700000000, 'chat' => $chat]],
                PinHandlerCommand::class,
            ],
            'message type, default namespace, CamelCase class' => [
                'message',
                ['video_chat_ended' => ['duration' => 1]],
                VideoChatEndedCommand::class,
            ],
            'update type, custom namespace, CamelCase class'  => [
                'chat_member',
                [
                    'chat'            => $chat,
                    'from'            => $user,
                    'date'            => 1700000000,
                    'old_chat_member' => ['status' => 'left', 'user' => $user],
                    'new_chat_member' => ['status' => 'member', 'user' => $user],
                ],
                ChatMemberCommand::class,
            ],
            'update type, default namespace, CamelCase class' => [
                'chat_join_request',
                ['chat' => $chat, 'from' => $user, 'user_chat_id' => 2, 'date' => 1700000000],
                ChatJoinRequestCommand::class,
            ],
        ];
    }

    /**
     * @dataProvider systemCommandTypeProvider
     */
    public function testTypeReachesASystemCommandHoweverItsClassNameIsWritten(
        string $update_type,
        array $payload,
        string $expected_class
    ): void {
        $telegram = $this->telegramWithPaths(['MessageTypes', 'DefaultNamespaceTypes']);

        $update = $update_type === 'message'
            ? $this->messageUpdate($payload)
            : new Update(['update_id' => 1508, $update_type => $payload], 'testbot');

        self::assertSame($expected_class, $telegram->processUpdate($update)->getDescription());
    }

    public function testFileOfALaterPathIsUsedWhenTheFirstIsNotForThisUser(): void
    {
        // Each path goes in front of the ones added before it.
        $telegram = $this->telegramWithPaths(['SameFile/User', 'SameFile/Admin']);
        self::assertStringEndsWith('SameFile/Admin', $telegram->getCommandsPaths()[0]);

        $response = $telegram->processUpdate($this->messageUpdate(['text' => '/role']));
        self::assertSame(UserRoleCommand::class, $response->getDescription());

        $telegram = $this->telegramWithPaths(['SameFile/User', 'SameFile/Admin']);
        $telegram->enableAdmin(1);

        $response = $telegram->processUpdate($this->messageUpdate(['text' => '/role']));
        self::assertSame(AdminRoleCommand::class, $response->getDescription());
    }

    /**
     * @return array<string, array{string, string|null}>
     */
    public function conflictingNameProvider(): array
    {
        return [
            'class name against the $name of another class' => ['taken', TakenCommand::class],
            '$name of the class with the taken class name'  => ['takenname', TakenCommand::class],
            'class name of the class with the stale $name'  => ['stale_copy', StaleCopyCommand::class],
            'unknown command, against a stale generic $name' => ['unknown', null],
        ];
    }

    /**
     * @dataProvider conflictingNameProvider
     */
    public function testClassNameWinsOverTheNameOfAnotherClass(string $command, ?string $expected_class): void
    {
        $telegram = $this->telegramWithPaths(['Conflicts']);

        // The command list is built again for every update, and must come out the same.
        foreach ([1, 2, 3] as $round) {
            $response = $telegram->processUpdate($this->messageUpdate(['text' => '/' . $command]));

            self::assertSame($expected_class, $response->getDescription(), 'Update ' . $round);
        }
    }

    public function testAddedClassDoesNotTakeTheClassNameOfACommandFile(): void
    {
        require_once self::COMMANDS_DIR . '/Added/Twin/ResolveNoNameCommand.php';
        $this->telegram->addCommandClass(AddedTwinCommand::class);

        $response = $this->telegram->processUpdate($this->messageUpdate(['text' => '/resolve_no_name']));
        self::assertSame(ResolveNoNameCommand::class, $response->getDescription());

        $response = $this->telegram->processUpdate($this->messageUpdate(['text' => '/addedtwin']));
        self::assertSame(AddedTwinCommand::class, $response->getDescription());
    }

    public function testMessageTypeDoesNotRunAnAddedUserCommandByItsClassName(): void
    {
        require_once self::COMMANDS_DIR . '/Added/Types/ContactCommand.php';
        $this->telegram->addCommandClass(ContactCommand::class);

        $response = $this->telegram->processUpdate($this->messageUpdate([
            'contact' => ['phone_number' => '1', 'first_name' => 'c'],
        ]));
        self::assertNull($response->getDescription());

        $response = $this->telegram->processUpdate($this->messageUpdate(['text' => '/contact']));
        self::assertSame(ContactCommand::class, $response->getDescription());
    }

    /**
     * Build a bot that loads its commands from the given directories of test command classes
     *
     * @param string[] $directories
     *
     * @return Telegram
     */
    private function telegramWithPaths(array $directories): Telegram
    {
        $telegram = new Telegram(self::$dummy_api_key, 'testbot');
        foreach ($directories as $directory) {
            $telegram->addCommandsPath(self::COMMANDS_DIR . '/' . $directory);
        }

        return $telegram;
    }

    /**
     * Build an update with a private message that carries the given fields
     *
     * @param array $fields
     *
     * @return Update
     */
    private function messageUpdate(array $fields): Update
    {
        return new Update([
            'update_id' => 1508,
            'message'   => [
                'message_id' => 1,
                'date'       => 1700000000,
                'from'       => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat'       => ['id' => 1, 'type' => 'private'],
            ] + $fields,
        ], 'testbot');
    }
}

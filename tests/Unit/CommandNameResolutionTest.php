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

use Dummy\NameResolution\NewchatmembersCommand;
use Dummy\NameResolution\ResolveAddedNameCommand;
use Dummy\NameResolution\ResolveCustomNameCommand;
use Dummy\NameResolution\ResolveNoNameCommand;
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

    public function testClassAliasDoesNotTakeANameThatAnotherCommandClaims(): void
    {
        $commands = $this->telegram->getCommandsList();

        self::assertInstanceOf(ResolveOtherNameCommand::class, $commands['resolveother']);
        self::assertArrayNotHasKey('resolveothername', $commands);
    }

    public function testMessageTypeReachesASystemCommandInACustomNamespace(): void
    {
        $response = $this->telegram->processUpdate($this->messageUpdate([
            'new_chat_members' => [['id' => 2, 'is_bot' => false, 'first_name' => 'b']],
        ]));

        self::assertSame(NewchatmembersCommand::class, $response->getDescription());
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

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

use Dummy\UpdateTypeCommands\Added\PollAdminCommand;
use Dummy\UpdateTypeCommands\Added\PollSystemCommand;
use Dummy\UpdateTypeCommands\Added\PollUserCommand;
use Longman\TelegramBot\Commands\UserCommands\PollCommand;
use Longman\TelegramBot\Entities\Update;
use Longman\TelegramBot\Telegram;

/**
 * A type reaches system commands only, so a user or admin command named like a type answers its own command.
 *
 * @link            https://github.com/php-telegram-bot/core/issues/1312
 * @package         UpdateTypeCommandTest
 */
class UpdateTypeCommandTest extends TestCase
{
    /**
     * @var string Directory of the test command classes
     */
    private const COMMANDS_DIR = __DIR__ . '/Commands/UpdateTypeTestCommands';

    protected function setUp(): void
    {
        require_once self::COMMANDS_DIR . '/Added/PollUserCommand.php';
        require_once self::COMMANDS_DIR . '/Added/PollSystemCommand.php';
        require_once self::COMMANDS_DIR . '/Added/PollAdminCommand.php';
        require_once self::COMMANDS_DIR . '/DefaultNamespace/PollCommand.php';
    }

    /**
     * A user command added with addCommandClass() does not receive the update of its type.
     */
    public function testPollUpdateDoesNotRunTheUserCommandAddedByName(): void
    {
        $telegram = $this->telegram();
        $telegram->addCommandClass(PollUserCommand::class);

        // The generic message command answers with an empty response.
        self::assertNull($telegram->processUpdate($this->pollUpdate())->getDescription());
    }

    /**
     * A user command from a commands path does not receive the update of its type either.
     */
    public function testPollUpdateDoesNotRunTheUserCommandFromACommandsPath(): void
    {
        $telegram = $this->telegram();
        $telegram->addCommandsPath(self::COMMANDS_DIR . '/Path');

        self::assertNull($telegram->processUpdate($this->pollUpdate())->getDescription());
    }

    /**
     * A user command of the default namespace, as the example bot has it, does not receive the
     * update of its type, nor a message of that type.
     */
    public function testPollUpdateAndMessageDoNotRunTheUserCommandOfTheDefaultNamespace(): void
    {
        $telegram = $this->telegram();
        $telegram->addCommandsPath(self::COMMANDS_DIR . '/DefaultNamespace');

        self::assertNull($telegram->processUpdate($this->pollUpdate())->getDescription());
        self::assertNull($telegram->processUpdate($this->pollMessage())->getDescription());
    }

    /**
     * An admin command named like a type does not receive that type, for an admin either.
     */
    public function testPollUpdateAndMessageDoNotRunTheAdminCommand(): void
    {
        $telegram = $this->telegram();
        $telegram->enableAdmin(1);
        $telegram->addCommandClass(PollAdminCommand::class);

        self::assertNull($telegram->processUpdate($this->pollUpdate())->getDescription());
        self::assertNull($telegram->processUpdate($this->pollMessage())->getDescription());
    }

    /**
     * A system command named like the type still receives its update.
     */
    public function testPollUpdateRunsTheSystemCommandNamedLikeIt(): void
    {
        $telegram = $this->telegram();
        $telegram->addCommandClass(PollSystemCommand::class);

        self::assertSame(PollSystemCommand::class, $telegram->processUpdate($this->pollUpdate())->getDescription());
    }

    /**
     * A message of the type does not run a user command named after it.
     */
    public function testPollMessageDoesNotRunTheUserCommand(): void
    {
        $telegram = $this->telegram();
        $telegram->addCommandClass(PollUserCommand::class);

        self::assertNull($telegram->processUpdate($this->pollMessage())->getDescription());
    }

    /**
     * The command still answers the command it is named after, wherever it was loaded from.
     */
    public function testTheUserCommandStillAnswersItsOwnCommand(): void
    {
        $telegram = $this->telegram();
        $telegram->addCommandClass(PollUserCommand::class);

        $response = $telegram->processUpdate($this->commandMessage('/poll'));
        self::assertSame(PollUserCommand::class, $response->getDescription());

        $telegram = $this->telegram();
        $telegram->addCommandsPath(self::COMMANDS_DIR . '/Path');

        $response = $telegram->processUpdate($this->commandMessage('/poll'));
        self::assertSame(\Dummy\UpdateTypeCommands\PollCommand::class, $response->getDescription());

        $telegram = $this->telegram();
        $telegram->addCommandsPath(self::COMMANDS_DIR . '/DefaultNamespace');

        $response = $telegram->processUpdate($this->commandMessage('/poll'));
        self::assertSame(PollCommand::class, $response->getDescription());
    }

    /**
     * A bot that answers with its own command classes
     *
     * @return Telegram
     */
    private function telegram(): Telegram
    {
        return new Telegram(self::$dummy_api_key, 'testbot');
    }

    /**
     * The fields of a poll
     *
     * @return array<string, mixed>
     */
    private function pollFields(): array
    {
        return [
            'id'                      => '513400513',
            'question'                => 'Test poll?',
            'options'                 => [['text' => 'Yes'], ['text' => 'No']],
            'total_voter_count'       => 0,
            'is_closed'               => false,
            'is_anonymous'            => true,
            'type'                    => 'regular',
            'allows_multiple_answers' => false,
        ];
    }

    /**
     * An update of type poll
     *
     * @return Update
     */
    private function pollUpdate(): Update
    {
        return new Update([
            'update_id' => 513400513,
            'poll'      => $this->pollFields(),
        ], 'testbot');
    }

    /**
     * A message that carries a poll
     *
     * @return Update
     */
    private function pollMessage(): Update
    {
        return new Update([
            'update_id' => 513400514,
            'message'   => [
                'message_id' => 1,
                'date'       => 1700000000,
                'from'       => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat'       => ['id' => 1, 'type' => 'private', 'first_name' => 'a'],
                'poll'       => $this->pollFields(),
            ],
        ], 'testbot');
    }

    /**
     * A private message that is the given command
     *
     * @param string $command
     *
     * @return Update
     */
    private function commandMessage(string $command): Update
    {
        return new Update([
            'update_id' => 513400515,
            'message'   => [
                'message_id' => 2,
                'date'       => 1700000000,
                'from'       => ['id' => 1, 'is_bot' => false, 'first_name' => 'a'],
                'chat'       => ['id' => 1, 'type' => 'private', 'first_name' => 'a'],
                'text'       => $command,
                'entities'   => [['type' => 'bot_command', 'offset' => 0, 'length' => strlen($command)]],
            ],
        ], 'testbot');
    }
}

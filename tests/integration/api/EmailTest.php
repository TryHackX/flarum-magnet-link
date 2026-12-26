<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Extension\ExtensionManager;
use Flarum\Formatter\Formatter;
use Flarum\Locale\LocaleManager;
use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Message;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class EmailTest extends MagnetTestCase
{
    private const NOTE = 'Magnet link, open the post on the forum to get it';

    /** @var list<Email> */
    private static array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        self::$sent = [];
        $this->extension('flarum-subscriptions');
        $this->setting('mail_driver', 'log');
        $this->extend((new Extend\Event())->listen(MessageSent::class, function (MessageSent $event) {
            self::$sent[] = $event->message;
        }));

        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 1, 'title' => 'Followed topic', 'user_id' => self::AUTHOR, 'first_post_id' => 1, 'comment_count' => 1, 'last_post_number' => 1, 'created_at' => Carbon::now()->subDay()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => self::AUTHOR, 'type' => 'comment', 'content' => '<t><p>Hello</p></t>', 'number' => 1, 'created_at' => Carbon::now()->subDay()],
            ],
            'discussion_user' => [
                ['user_id' => self::MEMBER, 'discussion_id' => 1, 'last_read_post_number' => 1, 'subscription' => 'follow'],
            ],
        ]);
    }

    private function loadTranslations(): void
    {
        $locales = $this->make(LocaleManager::class);

        $locales->addTranslations('en', __DIR__ . '/../../../resources/locale/en.yml');
        $locales->addTranslations('en', $this->make(ExtensionManager::class)->getExtension('flarum-subscriptions')->getPath() . '/locale/en.yml');
    }

    private function assertHidden(Email $email): void
    {
        foreach (['text' => (string) $email->getTextBody(), 'html' => (string) $email->getHtmlBody()] as $part => $body) {
            $this->assertStringContainsString(self::NOTE, $body, $part);
            $this->assertStringNotContainsString('magnet:?', $body, $part);
            $this->assertStringNotContainsStringIgnoringCase(self::HASH, $body, $part);
            $this->assertStringNotContainsString('MagnetLink', $body, $part);
        }
    }

    public static function posts(): array
    {
        return [
            'in tags' => ['[magnet]' . self::MAGNET . '[/magnet]'],
            'an odd closing tag' => ['[magnet:1]' . self::MAGNET . '[/magnet:1]'],
            'a tag with a value' => ['[magnet=1]' . self::MAGNET . '[/magnet]'],
            'a tag with a parameter' => ['[magnet x=1]' . self::MAGNET . '[/magnet]'],
            'a tag with a space' => ['[magnet ]' . self::MAGNET . '[/magnet]'],
            'a plain link' => [self::MAGNET],
        ];
    }

    #[Test]
    #[DataProvider('posts')]
    public function a_notification_has_a_note_instead_of_the_link(string $magnet): void
    {
        $this->loadTranslations();
        $this->database()->table('users')->where('id', self::MEMBER)->update(['preferences' => json_encode(['notify_newPost_email' => true])]);

        $response = $this->send($this->request('POST', '/api/posts', [
            'authenticatedAs' => self::AUTHOR,
            'json' => ['data' => ['type' => 'posts', 'attributes' => ['content' => "The release:\n\n{$magnet}\n\nEnjoy"], 'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]]]],
        ]));
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        $this->assertCount(1, self::$sent);
        $this->assertSame('member@machine.local', self::$sent[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('The release:', (string) self::$sent[0]->getTextBody());
        $this->assertStringContainsString('Enjoy', (string) self::$sent[0]->getTextBody());
        $this->assertHidden(self::$sent[0]);
    }

    #[Test]
    public function the_source_prepared_for_a_reader_has_no_link(): void
    {
        $this->loadTranslations();
        $formatter = $this->make(Formatter::class);
        $xml = $formatter->parse('**Take** [magnet=1]' . self::MAGNET . '[/magnet] and enjoy');

        $this->assertSame('**Take** [' . self::NOTE . '] and enjoy', $formatter->unparseFor(User::find(self::MEMBER), $xml));
        $this->assertStringContainsString(self::MAGNET, $formatter->unparse($xml));
    }

    #[Test]
    public function mails_of_other_extensions_are_cleaned_too(): void
    {
        $this->loadTranslations();

        foreach (['[magnet]' . self::MAGNET . '[/magnet]', '[MAGNET foo]' . self::MAGNET . '[/magnet foo]', self::MAGNET] as $source) {
            self::$sent = [];
            $this->make(Mailer::class)->send([], [], fn (Message $message) => $message->to('member@machine.local')->subject('x')
                ->text("Take \$1:\n{$source}\nEnjoy")
                ->html('<p>Take <span class="MagnetLink" data-token="abc"><span class="MagnetLink-placeholder">Magnet</span></span> Enjoy</p>'));

            $this->assertCount(1, self::$sent);
            $this->assertSame("Take \$1:\n[" . self::NOTE . "]\nEnjoy", self::$sent[0]->getTextBody());
            $this->assertSame('<p>Take <em>' . self::NOTE . '</em> Enjoy</p>', self::$sent[0]->getHtmlBody());
        }
    }
}

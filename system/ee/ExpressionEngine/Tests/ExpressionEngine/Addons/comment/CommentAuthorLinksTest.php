<?php

namespace ExpressionEngine\Tests\Addons\Comment;

use ExpressionEngine\Addons\Comment\Comment as CommentModule;
use ExpressionEngine\Addons\Comment\Service\Variables\Comment as CommentVariables;
use ExpressionEngine\Library\Security\XSS;
use ExpressionEngine\Model\Comment\Comment as CommentModel;
use ExpressionEngine\Model\Member\Member;
use ExpressionEngine\Service\Formatter\FormatterFactory;
use ExpressionEngine\Service\Model\Facade;
use ExpressionEngine\Service\Permission\Permission;
use PHPUnit\Framework\TestCase;

/**
 * Isolate the legacy classes from formatter tests that generate their own dependency types.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CommentAuthorLinksTest extends TestCase
{
    private $originalPost;

    /**
     * Load the EE6 rendering services used by stored comments and previews.
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->originalPost = $_POST;
        ee()->resetMocks();

        require_once SYSPATH . 'ee/ExpressionEngine/Boot/boot.common.php';
        require_once APPPATH . 'helpers/multibyte_helper.php';
        require_once APPPATH . 'core/Config.php';
        require_once APPPATH . 'core/Input.php';
        require_once APPPATH . 'core/Lang.php';
        require_once APPPATH . 'libraries/Extensions.php';
        require_once APPPATH . 'libraries/Functions.php';
        require_once APPPATH . 'libraries/Session.php';
        require_once APPPATH . 'libraries/Template.php';
        require_once APPPATH . 'libraries/Typography.php';
        require_once SYSPATH . 'ee/ExpressionEngine/Addons/comment/mod.comment.php';
        require_once SYSPATH . 'ee/ExpressionEngine/Addons/comment/Service/Variables/Comment.php';

        if (! defined('USERNAME_MAX_LENGTH')) {
            define('USERNAME_MAX_LENGTH', 75);
        }

        $session = $this->createStub(\EE_Session::class);
        $session->method('userdata')->willReturnMap([['member_id', false, 0]]);
        ee()->setMock('session', $session);
        ee()->setMock('config', $this->createStub(\EE_Config::class));
        ee()->setMock('input', $this->createPartialMock(\EE_Input::class, []));
        ee()->setMock('extensions', $this->createStub(\EE_Extensions::class));
        ee()->setMock('uri', (object) ['uri_string' => 'article']);
        ee()->setMock('localize', (object) ['now' => 100]);
        ee()->setMock('Permission', $this->createStub(Permission::class));
        ee()->setMock('Security/XSS', new XSS());
        ee()->setMock('Format', new FormatterFactory($this->createStub(\EE_Lang::class), $session, [], 0));

        $typography = $this->createStub(\EE_Typography::class);
        $typography->method('parse_type')->willReturnArgument(0);
        $typography->method('encode_email')->willReturnCallback(function ($email, $label = '') {
            return 'Email ' . ($label ?: $email) . ' at ' . $email;
        });
        ee()->setMock('typography', $typography);

        $guest = $this->createStub(Member::class);
        $guest->method('getValues')->willReturn([]);
        $model = $this->createStub(Facade::class);
        $model->method('make')->with('Member')->willReturn($guest);
        ee()->setMock('Model', $model);
    }

    /**
     * Restore the request and clear test service overrides.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_POST = $this->originalPost;
        ee()->resetMocks();
    }

    /**
     * Provide URLs with ordinary punctuation and previously encoded entities.
     *
     * @return array
     */
    public static function profileUrls(): array
    {
        return [
            'plain' => ['https://example.test/profile', 'https://example.test/profile'],
            'query parameters' => ['https://example.test/?a=one&b=two', 'https://example.test/?a=one&amp;b=two'],
            'encoded query parameters' => ['https://example.test/?a=one&amp;b=two', 'https://example.test/?a=one&amp;b=two'],
        ];
    }

    /**
     * Render stored URLs as both link destinations and labels.
     *
     * @dataProvider profileUrls
     * @param string $url
     * @param string $escapedUrl
     * @return void
     */
    public function testStoredAuthorLinks($url, $escapedUrl): void
    {
        $comment = $this->comment($url, "O'Neil & Co.", 'alex@example.test');
        $variables = (new CommentVariables($comment, [], []))->getTemplateVariables();
        $authorLink = '<a href="' . $escapedUrl . '">O&apos;Neil &amp; Co.</a>';
        $urlLink = '<a href="' . $escapedUrl . '">' . $escapedUrl . '</a>';

        $this->assertSame($authorLink, $variables['url_as_author']);
        $this->assertSame($authorLink, $variables['url_or_email_as_author']);
        $this->assertSame($urlLink, $variables['url_or_email_as_link']);
        $this->assertSame($url, $variables['url']);
        $this->assertSame('Thanks for the article.', $variables['comment']);
    }

    /**
     * Render the same three link variables and plain URL in a comment preview.
     *
     * @dataProvider profileUrls
     * @param string $url
     * @param string $escapedUrl
     * @return void
     */
    public function testPreviewAuthorLinks($url, $escapedUrl): void
    {
        $authorLink = '<a href="' . $escapedUrl . '">O&apos;Neil &amp; Co.</a>';
        $urlLink = '<a href="' . $escapedUrl . '">' . $escapedUrl . '</a>';

        $this->assertSame(
            implode('|', [$authorLink, $authorLink, $urlLink, $url, 'Thanks for the article.']),
            $this->preview($url, "O'Neil & Co.", 'alex@example.test')
        );
    }

    /**
     * Provide guest contact details and the expected labels when a URL is unavailable.
     *
     * @return array
     */
    public static function fallbackLabels(): array
    {
        return [
            'email' => ['alex@example.test', 'Email Alex Reader at alex@example.test', 'Email alex@example.test at alex@example.test'],
            'name' => ['', 'Alex Reader', 'Alex Reader'],
        ];
    }

    /**
     * Use the guest's email or name when the legacy URL member field is empty.
     *
     * @dataProvider fallbackLabels
     * @param string $email
     * @param string $authorLabel
     * @param string $urlLabel
     * @return void
     */
    public function testStoredGuestUrlFieldFallbacks($email, $authorLabel, $urlLabel): void
    {
        $comment = $this->comment('https://example.test/profile', 'Alex Reader', $email);
        $field = (object) ['field_id' => 1, 'field_name' => 'url'];
        $variables = (new CommentVariables($comment, [$field], ['url' => []]))->getTemplateVariables();

        $this->assertSame('', $variables['url']);
        $this->assertSame($email, $variables['url_or_email']);
        $this->assertSame('Alex Reader', $variables['url_as_author']);
        $this->assertSame($authorLabel, $variables['url_or_email_as_author']);
        $this->assertSame($urlLabel, $variables['url_or_email_as_link']);
    }

    /**
     * Use the guest's email or name in a preview without a URL.
     *
     * @dataProvider fallbackLabels
     * @param string $email
     * @param string $authorLabel
     * @param string $urlLabel
     * @return void
     */
    public function testPreviewFallbacks($email, $authorLabel, $urlLabel): void
    {
        $this->assertSame(
            implode('|', ['Alex Reader', $authorLabel, $urlLabel, '', 'Thanks for the article.']),
            $this->preview('', 'Alex Reader', $email)
        );
    }

    /**
     * Build a guest comment with the channel and entry used by its template variables.
     *
     * @param string $url
     * @param string $name
     * @param string $email
     * @return CommentModel
     */
    private function comment($url, $name, $email): CommentModel
    {
        $values = [
            'name' => $name, 'url' => $url, 'email' => $email, 'comment' => 'Thanks for the article.',
            'author_id' => 0, 'comment_id' => 1, 'entry_id' => 1, 'site_id' => 1, 'status' => 'o',
            'Channel' => (object) [
                'channel_name' => 'news', 'channel_title' => 'News', 'channel_url' => '', 'comment_url' => '',
                'comment_system_enabled' => true, 'comment_text_formatting' => 'none',
                'comment_html_formatting' => 'safe', 'comment_auto_link_urls' => 'n', 'comment_allow_img_urls' => 'n',
            ],
            'Entry' => (object) [
                'entry_id' => 1, 'author_id' => 1, 'channel_id' => 1, 'allow_comments' => true,
                'comment_expiration_date' => 0, 'url_title' => 'article', 'title' => 'Article',
            ],
        ];
        $comment = $this->createStub(CommentModel::class);
        $comment->method('__get')->willReturnCallback(function ($key) use ($values) {
            return $values[$key] ?? null;
        });

        return $comment;
    }

    /**
     * Render the submitted comment in an EE6 preview template.
     *
     * @param string $url
     * @param string $name
     * @param string $email
     * @return string
     */
    private function preview($url, $name, $email): string
    {
        require_once APPPATH . 'database/DB_driver.php';
        require_once APPPATH . 'database/DB_active_rec.php';
        require_once APPPATH . 'database/DB_result.php';

        $query = $this->createStub(\CI_DB_result::class);
        $query->method('num_rows')->willReturn(1);
        $settings = [
            'comment_max_chars' => 0, 'comment_text_formatting' => 'none',
            'comment_html_formatting' => 'safe', 'comment_auto_link_urls' => 'n', 'comment_allow_img_urls' => 'n',
        ];
        $query->method('row')->willReturnCallback(function ($key) use ($settings) {
            return $settings[$key];
        });
        $db = $this->createStub(\CI_DB_active_record::class);
        $db->method('get')->willReturn($query);
        ee()->setMock('db', $db);

        $functions = $this->createPartialMock(\EE_Functions::class, ['prep_conditionals']);
        $functions->method('prep_conditionals')->willReturnArgument(0);
        ee()->setMock('functions', $functions);
        $template = $this->createPartialMock(\EE_Template::class, []);
        $tags = ['url_as_author', 'url_or_email_as_author', 'url_or_email_as_link', 'url', 'comment'];
        $template->tagdata = '{' . implode('}|{', $tags) . '}';
        $template->var_single = array_combine($tags, $tags);
        ee()->setMock('TMPL', $template);
        $_POST = [
            'entry_id' => 1, 'comment' => 'Thanks for the article.', 'location' => '',
            'name' => $name, 'url' => $url, 'email' => $email,
        ];

        return (new CommentModule())->preview();
    }
}

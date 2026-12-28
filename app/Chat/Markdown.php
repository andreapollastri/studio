<?php

namespace App\Chat;

use Illuminate\Support\Facades\Cache;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * What an agent writes, as the chat shows it: GitHub's flavour, raw HTML
 * stripped, unsafe links dropped. A link opens beside Studio, and an image
 * stays a link: drawn, it would have the browser ask any address the agent was
 * talked into writing, with whatever the address carries.
 *
 * The same text is the same page, so it is kept: a chat is drawn again many
 * times while a turn runs.
 */
final class Markdown
{
    /** Part of the key: changes when the page drawn from the same text does. */
    private const VERSION = 1;

    private static ?MarkdownConverter $converter = null;

    /** @var array<string, string> drawn already in this request */
    private static array $drawn = [];

    public static function html(string $text): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $key = 'chat.markdown.'.self::VERSION.'.'.hash('xxh128', $text);

        return self::$drawn[$key] ??= strlen($text) < 400
            ? self::convert($text) // quicker to draw than to look up
            : Cache::remember($key, now()->addDay(), fn () => self::convert($text));
    }

    /**
     * The pages of many texts, asked of the cache in one go before they are drawn one by one.
     *
     * @param  iterable<string>  $texts
     */
    public static function prepare(iterable $texts): void
    {
        $wanted = [];

        foreach ($texts as $text) {
            $text = trim($text);
            $key = 'chat.markdown.'.self::VERSION.'.'.hash('xxh128', $text);

            if (strlen($text) >= 400 && ! isset(self::$drawn[$key])) {
                $wanted[$key] = true;
            }
        }

        if ($wanted === []) {
            return;
        }

        foreach (Cache::many(array_keys($wanted)) as $key => $html) {
            if (is_string($html)) {
                self::$drawn[$key] = $html;
            }
        }
    }

    private static function convert(string $text): string
    {
        return (string) (self::$converter ??= new MarkdownConverter(self::environment()))->convert($text);
    }

    private static function environment(): Environment
    {
        $environment = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 60]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        $environment->addRenderer(Link::class, new class implements NodeRendererInterface
        {
            public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
            {
                /** @var Link $node */
                return Markdown::link($node->getUrl(), $childRenderer->renderNodes($node->children()), (string) $node->getTitle());
            }
        }, 10);

        $environment->addRenderer(Image::class, new class implements NodeRendererInterface
        {
            public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
            {
                /** @var Image $node */
                $alt = trim(strip_tags($childRenderer->renderNodes($node->children())));

                return Markdown::link($node->getUrl(), $alt !== '' ? $alt : e($node->getUrl()), (string) $node->getTitle());
            }
        }, 10);

        return $environment;
    }

    /**
     * Only an address of the web, or mail, is a link: a path of the repository ("app/User.php") leads
     * nowhere from here, so it reads as code. $label is already HTML.
     *
     * @internal
     */
    public static function link(string $url, string $label, string $title = ''): HtmlElement
    {
        if (preg_match('~^(https?://|mailto:)~i', $url) !== 1) {
            return new HtmlElement('span', ['title' => $url], $label);
        }

        return new HtmlElement('a', ['href' => $url, 'target' => '_blank', 'rel' => 'noopener noreferrer nofollow', ...($title !== '' ? ['title' => $title] : [])], $label);
    }
}

<?php

namespace App\Services\Manual;

use Illuminate\Support\Facades\File;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\StringContainerHelper;
use App\Support\Manual;
use RuntimeException;

/**
 * W02 (owner, 2026-12-01): turns the manual's Markdown folder (docs/manual) into a folder of HTML pages that a browser
 * opens without the application (public/manual): the same tree, `README.md` → `index.html`, every other `x.md` →
 * `x.html`, pictures and other files copied as they are.
 *
 * - Links between the manual's pages point to the .html pages (anchors kept; headings get GitHub's ids, so
 *   `page.md#for-users` keeps working). Links to repository files outside the manual go to GitHub.
 * - Each page: its first heading as the title, a bar with «Εγχειρίδιο» (the manual's first page) and «Η εφαρμογή».
 * - The Markdown is ours (the repository), but raw HTML in it is still escaped: a page shows text, never runs code.
 *   The one exception is a named place, exactly `<a id="name"></a>` (GR01: the Greek edition keeps the English
 *   sections' ids this way, so every `page.md#section` link works in both editions).
 * - The target is emptied first, but only when it is a folder this builder made (marker file): a wrong --target
 *   never wipes anything else.
 */
final class ManualBuilder
{
    public const MARKER = '.manual-build';

    public const REPOSITORY = 'https://github.com/dipelaserasmus-del/electronic_protocol/blob/master/';

    /**
     * @param  string  $repoPath  where $source is inside the repository (for links that leave the manual)
     * @return array{pages: int, files: int}
     */
    public function build(string $source, string $target, string $repoPath = 'docs/manual'): array
    {
        $source = rtrim($source, '/');
        $target = rtrim($target, '/');
        if (! is_file($source.'/README.md')) {
            throw new RuntimeException("No manual in $source (README.md missing).");
        }
        $this->prepareTarget($target);

        $pages = 0;
        $files = 0;
        foreach (File::allFiles($source) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if (str_ends_with(strtolower($relative), '.md')) {
                $out = $target.'/'.self::htmlPath($relative);
                File::ensureDirectoryExists(dirname($out));
                file_put_contents($out, $this->page($file->getContents(), $relative, $repoPath));
                $pages++;
            } else {
                File::ensureDirectoryExists(dirname($target.'/'.$relative));
                File::copy($file->getPathname(), $target.'/'.$relative);
                $files++;
            }
        }
        file_put_contents($target.'/'.self::MARKER, "Built by php artisan manual:build from $repoPath; rebuilt (emptied) on every run.\n");

        return ['pages' => $pages, 'files' => $files];
    }

    /** `README.md` → `index.html`, `user/sign-in.md` → `user/sign-in.html`. */
    public static function htmlPath(string $mdPath): string
    {
        $dir = dirname($mdPath);
        $name = basename($mdPath);
        $html = strcasecmp($name, 'README.md') === 0 ? 'index.html' : preg_replace('/\.md$/i', '.html', $name);

        return ($dir === '.' ? '' : $dir.'/').$html;
    }

    private function prepareTarget(string $target): void
    {
        if (is_dir($target) && ! is_file($target.'/'.self::MARKER) && count(File::allFiles($target, true)) > 0) {
            throw new RuntimeException("$target is not empty and was not made by manual:build: nothing is deleted. Choose another --target.");
        }
        File::deleteDirectory($target);
        File::ensureDirectoryExists($target);
    }

    private function page(string $markdown, string $relative, string $repoPath): string
    {
        $title = null;
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'apply_id_to_heading' => true, 'id_prefix' => '', 'fragment_prefix' => '', 'insert' => 'after',
                'symbol' => '#', 'html_class' => 'anchor', 'aria_hidden' => true, 'title' => 'Σύνδεσμος σε αυτή την ενότητα',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addExtension(new HeadingPermalinkExtension());
        $environment->addRenderer(Anchor::class, new AnchorRenderer());
        $environment->addEventListener(DocumentParsedEvent::class, function (DocumentParsedEvent $event) use (&$title, $relative, $repoPath) {
            self::anchors($event);
            foreach ($event->getDocument()->iterator() as $node) {
                if ($node instanceof Link || $node instanceof Image) {
                    $node->setUrl($this->rewrite($node->getUrl(), $relative, $repoPath, $node instanceof Image));
                } elseif ($title === null && $node instanceof Heading && $node->getLevel() === 1) {
                    $title = trim(StringContainerHelper::getChildText($node));
                }
            }
        });
        $body = (string) (new MarkdownConverter($environment))->convert($markdown);
        $depth = substr_count($relative, '/');
        // GR01: the Greek edition (el/) is a manual of its own: its pages lead to its own first page
        $greek = str_starts_with($relative, Manual::GREEK.'/');

        return view('manual.page', [
            'title' => $title ?: basename($relative, '.md'),
            'body' => $body,
            'lang' => $greek ? 'el' : 'en',
            'home' => str_repeat('../', $depth - ($greek ? 1 : 0)).'index.html',
            'app' => str_repeat('../', $depth + 1),
        ])->render();
    }

    /** `<a id="name">` directly followed by `</a>` becomes an Anchor; any other raw HTML stays (and is escaped). */
    private static function anchors(DocumentParsedEvent $event): void
    {
        $found = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof HtmlInline && preg_match('/^<a id="([\p{L}\p{N}][\p{L}\p{N}_-]*)">$/Du', $node->getLiteral(), $m)) {
                $close = $node->next();
                if ($close instanceof HtmlInline && $close->getLiteral() === '</a>') {
                    $found[] = [$node, $close, $m[1]];
                }
            }
        }
        foreach ($found as [$open, $close, $id]) {
            $open->replaceWith(new Anchor($id));
            $close->detach();
        }
    }

    /** A relative link of the page at $relative: to the .html page, or (outside the manual) to GitHub. */
    private function rewrite(string $url, string $relative, string $repoPath, bool $image): string
    {
        if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, '/') || preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
            return $url;   // an anchor on the same page, a site path, http(s):, mailto: …
        }
        [$path, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $suffix = $fragment !== null ? '#'.$fragment : '';
        $resolved = self::normalise(dirname($relative).'/'.$path);
        if ($resolved === null || str_starts_with($resolved, '../')) {
            // outside the manual: the file on GitHub (where it lives in the repository)
            $inRepo = self::normalise($repoPath.'/'.dirname($relative).'/'.$path);

            return $inRepo === null || str_starts_with($inRepo, '../') ? $url : self::REPOSITORY.$inRepo.$suffix;
        }
        if (! $image && preg_match('/\.md$/i', $path)) {
            $path = preg_replace('/\.md$/i', '.html', $path);
            if (strcasecmp(basename($path), 'README.html') === 0) {
                $path = substr($path, 0, -strlen('README.html')).'index.html';
            }
        }

        return $path.$suffix;
    }

    /** `a/./b/../c` → `a/c`; a path climbing above its start keeps its leading `../`. */
    private static function normalise(string $path): ?string
    {
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                if ($parts !== [] && end($parts) !== '..') {
                    array_pop($parts);
                } else {
                    $parts[] = '..';
                }

                continue;
            }
            $parts[] = $part;
        }

        return $parts === [] ? null : implode('/', $parts);
    }
}

{{--
    W02: one page of the HTML manual (App\Services\Manual\ManualBuilder, `php artisan manual:build`). Self-contained:
    its styles are here, no script, so the folder opens from the web server or straight from a disk.
    $title (the page's first heading), $body (the converted Markdown, raw HTML in it escaped), $lang (el for the Greek
    edition, en for the English one), $home (relative link to the edition's first page), $app (relative link to the
    application, the site's root).
--}}
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · Εγχειρίδιο · Ηλ. Πρωτόκολλο ΘΗΣΕΑΣ</title>
    <style>
        :root { --ink: #1f2a33; --muted: #5b6770; --line: #dde3e8; --accent: #2c5f8a; --paper: #fbf7f0; }
        * { box-sizing: border-box; }
        body { margin: 0; color: var(--ink); background: var(--paper); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans", Arial, sans-serif; }
        .bar { position: sticky; top: 0; z-index: 1; display: flex; gap: 1rem; align-items: center; padding: .6rem 1rem; background: var(--accent); }
        .bar a { color: #fff; text-decoration: none; font-weight: 500; }
        .bar a:hover { text-decoration: underline; }
        .bar .app { margin-left: auto; opacity: .9; font-weight: 400; }
        main { max-width: 52rem; margin: 0 auto; padding: 1.5rem 1.25rem 4rem; background: #fff; min-height: calc(100vh - 2.8rem); box-shadow: 0 0 0 1px var(--line); }
        h1, h2, h3, h4 { line-height: 1.25; margin: 1.6em 0 .6em; }
        h1 { margin-top: .4em; font-size: 2rem; color: var(--accent); }
        h2 { padding-bottom: .25em; border-bottom: 1px solid var(--line); }
        a { color: var(--accent); }
        p:has(> a[id]:only-child:empty) { margin: 0; }   /* a named place (<a id>) takes no room */
        [id] { scroll-margin-top: 3.5rem; }   /* a #section link stops below the sticky bar (W04) */
        .anchor { margin-left: .4em; color: var(--line); text-decoration: none; font-weight: 400; }
        h1:hover .anchor, h2:hover .anchor, h3:hover .anchor, h4:hover .anchor { color: var(--muted); }
        img { max-width: 100%; height: auto; border: 1px solid var(--line); border-radius: .4rem; }
        table { border-collapse: collapse; width: 100%; margin: 1em 0; display: block; overflow-x: auto; }
        th, td { border: 1px solid var(--line); padding: .4em .6em; text-align: left; vertical-align: top; }
        th { background: #f3f6f8; }
        code { font-size: .9em; background: #f3f6f8; padding: .1em .3em; border-radius: .25rem; }
        pre { background: #f3f6f8; padding: .8em 1em; overflow-x: auto; border-radius: .4rem; }
        pre code { padding: 0; background: none; }
        blockquote { margin: 1em 0; padding: .2em 1em; border-left: 4px solid var(--line); color: var(--muted); }
        @media print { .bar { display: none; } main { box-shadow: none; max-width: none; } }
    </style>
</head>
<body>
<nav class="bar" aria-label="Εγχειρίδιο">
    <a href="{{ $home }}">Εγχειρίδιο χρήσης</a>
    <a class="app" href="{{ $app }}">Η εφαρμογή →</a>
</nav>
<main>
{!! $body !!}
</main>
</body>
</html>

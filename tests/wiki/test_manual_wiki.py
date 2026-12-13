"""GR02: tools/manual_wiki.py on an invented little manual (both editions) in a temporary folder.

Run: python3 tests/wiki/test_manual_wiki.py -v   (CI: «Progress tracker & data hygiene»)
"""
import os
import pathlib
import sys
import tempfile
import unittest

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parents[2] / 'tools'))
import manual_wiki as wiki  # noqa: E402

PAGES = {
    'README.md': '# Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: manual\n\n[Users](user/index.md) · [Ελληνικά](el/README.md)\n',
    'user/index.md': '# User manual\n\n- [Search](search.md#search-words)\n- [Trash](trash.md)\n- [Admin trash](../admin/trash.md)\n',
    'user/search.md': '# Search\n\n![The box](../img/search.png)\n\n## Search words\n\n```bash\n[not a link](trash.md)\n```\n\n'
                      'See [the guide](../../SEARCH.md#for-users), [ΑΡΙΑΔΝΗ](https://example.test/a.md) and [here](#search-words).\n',
    'user/trash.md': '# The trash\n\nText.\n',
    'admin/index.md': "# Administrator's manual\n\n[Trash](trash.md)\n",
    'admin/trash.md': '# The trash\n\nAdmin text.\n',
    'sysops/index.md': "# `ops.sh`: the system operator's tool\n\nText.\n",
    'el/README.md': '# Ηλεκτρονικό Πρωτόκολλο ΘΗΣΕΑΣ: εγχειρίδιο\n\n[Χρήστες](user/index.md) · [English](../README.md)\n',
    'el/user/index.md': '# Εγχειρίδιο χρήστη\n\n- [Αναζήτηση](search.md#search-words)\n- [Ο κάδος](trash.md)\n',
    'el/user/search.md': '# Αναζήτηση\n\n![Το πλαίσιο](../../img/search.png)\n\n<a id="search-words"></a>\n## Λέξεις αναζήτησης\n',
    'el/user/trash.md': '# Ο κάδος\n\nΚείμενο.\n',
    'el/admin/index.md': '# Εγχειρίδιο διαχειριστή\n\n[Ο κάδος](trash.md)\n',
    'el/admin/trash.md': '# Ο κάδος\n\nΚείμενο.\n',
    'el/sysops/index.md': '# Εγχειρίδιο διακομιστή\n\nΚείμενο.\n',
}


class ManualWikiTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.cwd = os.getcwd()
        root = pathlib.Path(self.tmp.name)
        for rel, text in PAGES.items():
            path = root / 'docs/manual' / rel
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(text, encoding='utf-8')
        (root / 'docs/manual/img').mkdir()
        (root / 'docs/manual/img/search.png').write_bytes(b'PNG')
        (root / 'docs/SEARCH.md').write_text('# Search\n', encoding='utf-8')
        os.chdir(root)
        self.out = root / 'wiki'

    def tearDown(self):
        os.chdir(self.cwd)
        self.tmp.cleanup()

    def build(self):
        count, problems = wiki.build(self.out)
        self.assertEqual([], problems)
        return count

    def page(self, name):
        return (self.out / (name + '.md')).read_text(encoding='utf-8')

    def test_every_page_of_both_editions_is_named_after_its_title(self):
        self.assertEqual(len(PAGES), self.build())
        names = sorted(p.name for p in self.out.iterdir())
        for name in ['Search.md', 'Αναζήτηση.md', 'User-manual.md', 'Εγχειρίδιο-χρήστη.md', 'Administrators-manual.md',
                     'ops-sh-–-the-system-operators-tool.md', 'Ηλεκτρονικό-Πρωτόκολλο-ΘΗΣΕΑΣ-–-manual.md',
                     'Home.md', '_Sidebar.md', '_Footer.md']:
            self.assertIn(name, names)

    def test_two_pages_with_one_title_get_their_part(self):
        self.build()
        for name in ['The-trash-–-User', 'The-trash-–-Administrator', 'Ο-κάδος-–-Χρήστης', 'Ο-κάδος-–-Διαχειριστής']:
            self.assertTrue((self.out / (name + '.md')).exists(), name)
        self.assertIn('[Admin trash](The-trash-–-Administrator)', self.page('User-manual'))
        self.assertIn('[Ο κάδος](Ο-κάδος-–-Διαχειριστής)', self.page('Εγχειρίδιο-διαχειριστή'))

    def test_links_pictures_and_code(self):
        self.build()
        search = self.page('Search')
        self.assertNotIn('# Search\n', search.split('##')[0], 'the first heading: the wiki shows the name instead')
        self.assertIn('![The box](' + wiki.RAW + 'docs/manual/img/search.png)', search)
        self.assertIn('[the guide](' + wiki.BLOB + 'docs/SEARCH.md#for-users)', search)
        self.assertIn('[ΑΡΙΑΔΝΗ](https://example.test/a.md)', search, 'other sites untouched')
        self.assertIn('[here](#search-words)', search)
        self.assertIn('[not a link](trash.md)', search, 'code blocks untouched')
        self.assertIn('[Search](Search#search-words)', self.page('User-manual'))
        el = self.page('Αναζήτηση')
        self.assertIn('![Το πλαίσιο](' + wiki.RAW + 'docs/manual/img/search.png)', el)
        self.assertIn('<a id="search-words"></a>', el)
        self.assertIn('[English](Ηλεκτρονικό-Πρωτόκολλο-ΘΗΣΕΑΣ-–-manual)', self.page('Ηλεκτρονικό-Πρωτόκολλο-ΘΗΣΕΑΣ-–-εγχειρίδιο'))
        self.assertIn('[Ελληνικά](Ηλεκτρονικό-Πρωτόκολλο-ΘΗΣΕΑΣ-–-εγχειρίδιο)', self.page('Ηλεκτρονικό-Πρωτόκολλο-ΘΗΣΕΑΣ-–-manual'))

    def test_home_and_sidebar_lead_to_both_editions(self):
        self.build()
        home, sidebar = self.page('Home'), self.page('_Sidebar')
        for name in ['Εγχειρίδιο-χρήστη', 'User-manual', 'Εγχειρίδιο-διακομιστή', 'ops-sh-–-the-system-operators-tool']:
            self.assertIn(f']({name})', home)
            self.assertIn(f']({name})', sidebar)
        self.assertLess(sidebar.index('Ελληνικά'), sidebar.index('English'))
        self.assertIn('docs/manual', self.page('_Footer'))

    def test_the_project_pages_in_docs_wiki_are_added_and_linked(self):
        pathlib.Path('docs/wiki').mkdir()
        pathlib.Path('docs/wiki/project-pages.md').write_text(
            '# Σελίδες για το έργο · Pages about the project\n\n[Versions](https://claude.ai/artifact/abc) · '
            '[the report](../reports/VERSIONS.md)\n', encoding='utf-8')
        pathlib.Path('docs/reports').mkdir()
        pathlib.Path('docs/reports/VERSIONS.md').write_text('# Versions\n', encoding='utf-8')
        self.assertEqual(len(PAGES), self.build(), 'the count is the manual\'s pages')
        page = self.page('Σελίδες-για-το-έργο-Pages-about-the-project')
        self.assertNotIn('# Σελίδες', page, 'the first heading: the wiki shows the name instead')
        self.assertIn('[Versions](https://claude.ai/artifact/abc)', page)
        self.assertIn('[the report](' + wiki.BLOB + 'docs/reports/VERSIONS.md)', page)
        for name in ['Home', '_Sidebar']:
            self.assertIn('](Σελίδες-για-το-έργο-Pages-about-the-project)', self.page(name))
        self.assertIn('docs/wiki', self.page('Home'))

    def test_without_docs_wiki_home_and_sidebar_are_as_before(self):
        self.build()
        self.assertNotIn('Το έργο', self.page('Home') + self.page('_Sidebar'))

    def test_a_rebuild_keeps_the_wikis_git_and_drops_removed_pages(self):
        self.out.mkdir()
        (self.out / '.git').mkdir()
        (self.out / '.git/HEAD').write_text('ref', encoding='utf-8')
        (self.out / 'Old-page.md').write_text('gone', encoding='utf-8')
        self.build()
        self.assertTrue((self.out / '.git/HEAD').exists())
        self.assertFalse((self.out / 'Old-page.md').exists())

    def test_broken_links_and_pictures_are_reported(self):
        pathlib.Path('docs/manual/user/trash.md').write_text('# The trash\n\n[x](nowhere.md) ![y](../img/none.png)\n',
                                                              encoding='utf-8')
        _, problems = wiki.build(self.out)
        self.assertEqual(['user/trash.md: link to a missing page nowhere.md', 'user/trash.md: no picture ../img/none.png'],
                         problems)


    def test_the_repository_comes_from_ci_or_the_checkouts_remote(self):
        self.assertEqual('dipelaserasmus-del/ariadne', wiki.repository_from_url('https://github.com/dipelaserasmus-del/ariadne'))
        self.assertEqual('dipelaserasmus-del/ariadne', wiki.repository_from_url('https://github.com/dipelaserasmus-del/ariadne.git'))
        self.assertEqual('a/b', wiki.repository_from_url('git@github.com:a/b.git'))
        self.assertIsNone(wiki.repository_from_url('https://example.test/a/b'))
        old = os.environ.get('GITHUB_REPOSITORY')
        os.environ['GITHUB_REPOSITORY'] = 'x/y'
        try:
            self.assertEqual('x/y', wiki.repository())
        finally:
            if old is None:
                del os.environ['GITHUB_REPOSITORY']
            else:
                os.environ['GITHUB_REPOSITORY'] = old


if __name__ == '__main__':
    unittest.main()

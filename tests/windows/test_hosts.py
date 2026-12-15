#!/usr/bin/env python3
"""P20: tools/windows/protokollo-hosts.ps1 (and its .cmd) on a hosts file of invented lines, never Windows' own.

    HOSTS_TOOL=pwsh        python tests/windows/test_hosts.py -v   (default: PowerShell 7, also on Linux)
    HOSTS_TOOL=powershell  Windows PowerShell 5.1
    HOSTS_TOOL=cmd         cmd /c protokollo-hosts.cmd (Windows; CI's runner is an administrator, so no prompt)
CI runs it in the «Full-backup converters» job, next to the other PowerShell tool.
"""
import os
import subprocess
import tempfile
import unittest

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
TOOLS = os.path.join(ROOT, 'tools', 'windows')
TOOL = os.environ.get('HOSTS_TOOL', 'pwsh')
MARKER = '# theseus / ariadne: protokollo-hosts.ps1 (P20)'

# a hosts file as Windows ships it, plus a line of the office's own (invented addresses only)
STOCK = ('# Copyright (c) 1993-2009 Microsoft Corp.\r\n'
         '#\r\n'
         '# localhost name resolution is handled within DNS itself.\r\n'
         '#\t127.0.0.1       localhost\r\n'
         '192.168.1.50 printer.office.local\r\n')


class HostsScriptTest(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.mkdtemp()
        self.hosts = os.path.join(self.dir, 'hosts')

    def write(self, text):
        with open(self.hosts, 'w', newline='', encoding='utf-8') as f:
            f.write(text)

    def read(self, path=None):
        with open(path or self.hosts, newline='', encoding='utf-8') as f:
            return f.read()

    def run_tool(self, *args):
        args = list(args) + ['-HostsPath', self.hosts]
        if TOOL == 'cmd':
            line = subprocess.list2cmdline([os.path.join(TOOLS, 'protokollo-hosts.cmd')] + args)
            command = 'cmd /d /s /c "%s"' % line
        else:
            command = [TOOL, '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File',
                       os.path.join(TOOLS, 'protokollo-hosts.ps1')] + args
        done = subprocess.run(command, stdin=subprocess.DEVNULL, stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                              timeout=120)
        return done.returncode, done.stdout.decode('utf-8', 'replace')

    def test_adds_both_names_after_the_files_own_lines_and_keeps_the_original(self):
        self.write(STOCK)
        code, out = self.run_tool('-ServerAddress', '192.168.1.10')
        self.assertEqual(code, 0, out)
        self.assertIn('Done', out)
        self.assertEqual(self.read(), STOCK + '\r\n' + MARKER + '\r\n'
                         '192.168.1.10 theseus.protokollo.local\r\n'
                         '192.168.1.10 ariadne.protokollo.local\r\n')
        self.assertEqual(self.read(self.hosts + '.before-protokollo'), STOCK)

    def test_a_missing_file_is_created(self):
        code, out = self.run_tool('-ServerAddress', '10.0.0.7')
        self.assertEqual(code, 0, out)
        self.assertEqual(self.read(), MARKER + '\r\n10.0.0.7 theseus.protokollo.local\r\n'
                         '10.0.0.7 ariadne.protokollo.local\r\n')

    def test_a_second_run_changes_nothing(self):
        self.write(STOCK)
        self.run_tool('-ServerAddress', '192.168.1.10')
        first = self.read()
        code, out = self.run_tool('-ServerAddress', '192.168.1.10')
        self.assertEqual(code, 0, out)
        self.assertIn('Already set', out)
        self.assertEqual(self.read(), first)

    def test_a_new_address_replaces_the_old_lines_and_the_first_copy_is_kept(self):
        self.write(STOCK)
        self.run_tool('-ServerAddress', '192.168.1.10')
        code, out = self.run_tool('-ServerAddress', '192.168.1.24')
        self.assertEqual(code, 0, out)
        text = self.read()
        self.assertNotIn('192.168.1.10', text)
        self.assertEqual(text.count(MARKER), 1)
        self.assertEqual(text.count('theseus.protokollo.local'), 1)
        self.assertIn('192.168.1.24 ariadne.protokollo.local\r\n', text)
        self.assertEqual(self.read(self.hosts + '.before-protokollo'), STOCK)

    def test_names_written_by_hand_are_taken_out_other_names_on_their_line_stay(self):
        self.write(STOCK + '10.1.1.1 THESEUS.protokollo.local\r\n'
                   '10.1.1.2 ariadne.protokollo.local nas.office.local # the NAS\r\n')
        code, out = self.run_tool('-ServerAddress', '192.168.1.10')
        self.assertEqual(code, 0, out)
        text = self.read()
        self.assertNotIn('10.1.1.1', text)
        self.assertIn('10.1.1.2 nas.office.local # the NAS\r\n', text)
        self.assertEqual(text.lower().count('theseus.protokollo.local'), 1)

    def test_remove_takes_out_only_the_two_names(self):
        self.write(STOCK)
        self.run_tool('-ServerAddress', '192.168.1.10')
        code, out = self.run_tool('-Remove')
        self.assertEqual(code, 0, out)
        self.assertIn('Removed', out)
        self.assertEqual(self.read(), STOCK)
        code, out = self.run_tool('-Remove')
        self.assertEqual(code, 0, out)
        self.assertIn('Nothing to remove', out)

    def test_a_wrong_address_stops_and_changes_nothing(self):
        self.write(STOCK)
        for bad in ('theseus', '192.168.1', '192.168.1.300', '127.0.0.1', 'fe80::1'):
            code, out = self.run_tool('-ServerAddress', bad)
            self.assertEqual(code, 1, bad + ': ' + out)
            self.assertIn('STOPPED', out)
            self.assertEqual(self.read(), STOCK)
            self.assertFalse(os.path.exists(self.hosts + '.before-protokollo'))

    def test_the_script_is_plain_ascii_for_windows_powershell_5(self):
        with open(os.path.join(TOOLS, 'protokollo-hosts.ps1'), 'rb') as f:
            data = f.read()
        self.assertTrue(all(b < 128 for b in data), 'non-ASCII bytes in protokollo-hosts.ps1')


if __name__ == '__main__':
    unittest.main()

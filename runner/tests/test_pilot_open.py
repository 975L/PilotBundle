# (c) 2026: 975L <contact@975l.com>
# (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
#
# This source file is subject to the MIT license that is bundled
# with this source code in the file LICENSE.

# Tests of the opening handler: the link read, the path refused outside the folders allowed or as a program, the opener and the desktop tools run by their absolute path, nothing opened for real

import importlib.util
import os
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

# The handler imports PyYAML: an interpreter without it skips these tests and says why
try:
    import yaml  # noqa: F401
except ImportError as missing:
    raise unittest.SkipTest(f'Opening handler tests skipped, {missing.name} is not installed') from missing

RUNNER = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(RUNNER))
os.environ.setdefault('PILOT_HOME', tempfile.mkdtemp())

spec = importlib.util.spec_from_file_location('pilot_open', RUNNER / 'pilot-open.py')
opener = importlib.util.module_from_spec(spec)
spec.loader.exec_module(opener)


class OpenTest(unittest.TestCase):
    def setUp(self):
        self.root = Path(tempfile.mkdtemp()).resolve()
        (self.root / 'item-1.txt').write_text('item-1\n')
        (self.root / 'item-1.sh').write_text('echo item-1\n')

    # Checks only a pilot-open link gives a path, resolved so that a ".." cannot leave its folder unseen
    def test_path_of(self):
        self.assertIsNone(opener.path_of('https://example.com/item-1'))
        self.assertIsNone(opener.path_of('file:///etc/passwd'))
        self.assertEqual(self.root.parent / 'item-1.txt', opener.path_of(f'pilot-open://{self.root}/../item-1.txt'))

    # Checks a path outside the folders allowed, missing or a program is refused, a file inside them let through
    def test_refusal(self):
        self.assertIsNone(opener.refusal(self.root / 'item-1.txt', [self.root]))
        self.assertIn('outside', opener.refusal(Path('/etc/passwd'), [self.root]))
        self.assertIn('does not exist', opener.refusal(self.root / 'item-2.txt', [self.root]))
        self.assertIn('is a program', opener.refusal(self.root / 'item-1.sh', [self.root]))

    # Checks the opener is run by its absolute path with the path as its only argument, and nothing runs when no opener is found
    def test_open_path(self):
        path = self.root / 'item-1.txt'
        with mock.patch.object(opener.shutil, 'which', return_value='/usr/bin/xdg-open'), mock.patch.object(opener.subprocess, 'Popen') as popen:
            opener.open_path(path)
        self.assertEqual(['/usr/bin/xdg-open', str(path)], popen.call_args.args[0])

        with mock.patch.object(opener.shutil, 'which', return_value=None), mock.patch.object(opener.subprocess, 'Popen') as popen:
            with self.assertRaises(SystemExit):
                opener.open_path(path)
        popen.assert_not_called()

    # Checks a desktop tool is run by its absolute path, one the computer lacks being skipped
    def test_desktop(self):
        with mock.patch.object(opener.shutil, 'which', return_value='/usr/bin/notify-send'), mock.patch.object(opener.subprocess, 'run') as run:
            self.assertTrue(opener.desktop('notify-send', 'Pilot', 'item-1'))
        self.assertEqual(['/usr/bin/notify-send', 'Pilot', 'item-1'], run.call_args.args[0])

        with mock.patch.object(opener.shutil, 'which', return_value=None), mock.patch.object(opener.subprocess, 'run') as run:
            self.assertFalse(opener.desktop('notify-send', 'Pilot', 'item-1'))
        run.assert_not_called()


if __name__ == '__main__':
    unittest.main()

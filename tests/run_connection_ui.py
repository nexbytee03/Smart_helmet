"""Isolated UI regression runner. Requires PHP, MySQL, Node and Playwright/Chromium.
Use HELMET_TEST_PHP, HELMET_TEST_MYSQL, NODE_BINARY and NODE_PATH if needed.
"""
import os, subprocess
from pathlib import Path
from test_supervisor_revision import SupervisorRevision
import test_portal

if __name__ == '__main__':
    SupervisorRevision.setUpClass()
    try:
        subprocess.run([
            os.environ.get('NODE_BINARY', 'node'),
            str(Path(__file__).with_name('connection_ui.cjs')),
        ], env=dict(os.environ, TEST_URL=test_portal.BASE), check=True)
    finally:
        SupervisorRevision.doClassCleanups()

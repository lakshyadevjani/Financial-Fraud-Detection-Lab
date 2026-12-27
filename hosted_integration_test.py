"""Real PHP HTTP checks with no MySQL. Can also target a disposable Docker container."""
import os
import re
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar
from pathlib import Path
from socket import socket

ROOT = Path(__file__).resolve().parent


class HostedTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.proc = None
        cls.base = os.environ.get("HOSTED_TEST_URL")
        if not cls.base:
            with socket() as sock:
                sock.bind(("127.0.0.1", 0))
                port = sock.getsockname()[1]
            cls.base = f"http://127.0.0.1:{port}"
            cls.log = tempfile.TemporaryFile()
            cls.proc = subprocess.Popen(
                ["php", "-S", f"127.0.0.1:{port}", "-t", "hosted"],
                cwd=ROOT, stdout=cls.log, stderr=cls.log,
                env={**os.environ, "APP_HTTPS": "0", "FRAUD_SESSION_KEY": "ci-test-only-" + "x" * 48},
            )
        for _ in range(100):
            try:
                with urllib.request.urlopen(cls.base + "/health.php", timeout=3) as response:
                    if response.read() == b"ok":
                        return
            except (OSError, urllib.error.URLError):
                time.sleep(.2)
        cls.tearDownClass()
        raise RuntimeError("Hosted PHP did not start")

    @classmethod
    def tearDownClass(cls):
        if cls.proc:
            cls.proc.terminate()
            cls.proc.wait(timeout=5)
            cls.log.close()

    def client(self):
        jar = CookieJar()
        return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar)), jar

    def req(self, client, path="/", fields=None, headers=None):
        data = urllib.parse.urlencode(fields).encode() if fields is not None else None
        req = urllib.request.Request(self.base + path, data, headers or {})
        try:
            with client.open(req, timeout=8) as res:
                return res.status, res.read().decode(), res.headers, res.url
        except urllib.error.HTTPError as err:
            with err:
                return err.code, err.read().decode(), err.headers, err.url

    @staticmethod
    def csrf(body):
        return re.search(r'name="csrf" value="([a-f0-9]{48})"', body)[1]

    def test_guest_transfer_review_isolation_and_reset(self):
        a, jar = self.client()
        b, _ = self.client()
        code, page, headers, _ = self.req(a)
        self.assertEqual(code, 200)
        self.assertIn("Transactions in scope</span><strong>26", page)
        self.assertIn("Review candidates</span><strong class=\"amber\">8", page)
        self.assertIn("HttpOnly", headers["Set-Cookie"])
        self.assertIn("SameSite=Strict", headers["Set-Cookie"])
        self.assertIn("Large legitimate payment",page)
        self.assertIn("script-src 'none'", headers["Content-Security-Policy"])
        token = self.csrf(page)
        self.assertEqual(self.req(a, fields={"action":"exercise","exercise":"unusual"})[0],403)
        self.assertEqual(self.req(a,fields={"csrf":token,"action":"exercise","exercise":"arbitrary"})[0],400)
        code, page, _, url = self.req(a,fields={"csrf":token,"action":"exercise","exercise":"unusual"})
        self.assertEqual(code,200)
        self.assertIn("id=27",url)
        self.assertIn("Transactions in scope</span><strong>27",page)
        self.assertIn("<h3>TX-27</h3>",page)
        self.assertIn("Simulated fraud",page)
        self.assertIn("Review candidate",page)
        params = dict(csrf=token,mode="demo",filter="all",page="1",id="27",status="Investigating",
                      note="Verify fictional authorization")
        self.assertEqual(self.req(a,fields={**params,"note":"private data"})[0],400)
        self.assertEqual(self.req(a,fields={**params,"id":"999"})[0],400)
        code, page, _, _ = self.req(a,fields=params)
        self.assertEqual(code,200)
        self.assertIn("Investigating</span><strong>1",page)
        self.assertRegex(page,r'<option\s+selected>Investigating</option>')
        self.assertIn("Verify fictional authorization</option>",page)
        _, isolated, _, _ = self.req(b)
        self.assertIn("Transactions in scope</span><strong>26",isolated)
        self.assertIn("Investigating</span><strong>0",isolated)
        self.assertEqual(self.req(a,"/?mode=ledger")[0],400)
        self.assertEqual(self.req(a,fields={**params,"mode":"ledger"})[0],400)
        code, page, _, _ = self.req(a,fields={"csrf":token,"action":"reset"})
        self.assertEqual(code,200)
        self.assertIn("Transactions in scope</span><strong>26",page)
        self.assertNotEqual(self.csrf(page),token)

    def test_private_routes_and_cookie_tampering(self):
        a, jar = self.client()
        code, page, _, _ = self.req(a)
        token=self.csrf(page)
        code, page, _, _ = self.req(a,fields={"csrf":token,"action":"exercise","exercise":"routine"})
        self.assertIn("Transactions in scope</span><strong>27",page)
        for path in ("/Transfer.php","/login.php","/capstonebank.sql","/fraud_model/model.json",
                     "/hosted_state.php","/../fraud.php","/.env","/bank_integration_test.py"):
            self.assertIn(self.req(a,path)[0],(400,403,404),path)
        # A modified signed workspace cannot be used to alter server-verified state.
        cookie=next(iter(jar))
        cookie.value=cookie.value[:-1]+("0" if cookie.value[-1]!="0" else "1")
        code, page, _, _=self.req(a)
        self.assertEqual(code,200)
        self.assertIn("Transactions in scope</span><strong>26",page)
        self.assertNotEqual(self.csrf(page),token)


if __name__ == "__main__":
    unittest.main(verbosity=2)

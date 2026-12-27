"""Exercise a disposable MySQL test schema via the real PHP HTTP application.

The CI job imports capstonebank.sql, restricts the app user to SELECT, INSERT,
UPDATE and creates a test-only trigger that rejects a history insert of 13.
Never point this test at a pre-existing database. All input is fictional.
"""
import concurrent.futures
import decimal
import http.cookiejar
import os
from pathlib import Path
import re
import secrets
import signal
import socket
import subprocess
import tempfile
import time
import unittest
import urllib.parse
import urllib.request
import urllib.error
from html.parser import HTMLParser

ROOT = Path(__file__).resolve().parent
PASSWORD = secrets.token_urlsafe(24)
PHP = os.environ.get("PHP_CLI", "php")


class TableRows(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.rows, self.row, self.cell = [], None, None
        self.feed(html)

    def handle_starttag(self, tag, attrs):
        if tag == "tr":
            self.row = []
        elif tag == "td" and self.row is not None:
            self.cell = []

    def handle_data(self, data):
        if self.cell is not None:
            self.cell.append(data)

    def handle_endtag(self, tag):
        if tag == "td" and self.cell is not None and self.row is not None:
            self.row.append("".join(self.cell).strip())
            self.cell = None
        elif tag == "tr" and self.row is not None:
            if self.row:
                self.rows.append(self.row)
            self.row = None


class Client:
    def __init__(self, base):
        self.base = base
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())
        )

    def request(self, path, fields=None):
        body = None if fields is None else urllib.parse.urlencode(fields).encode()
        req = urllib.request.Request(self.base + path, data=body)
        try:
            with self.opener.open(req, timeout=12) as result:
                return result.status, result.read().decode()
        except urllib.error.HTTPError as err:
            return err.code, err.read().decode()

    @staticmethod
    def field(html, name):
        match = re.search(r'name="' + re.escape(name) + r'" value="([^"]+)"', html)
        if not match:
            raise AssertionError("Missing form field: " + name)
        return match.group(1)

    def login(self):
        code, html = self.request("/login.php")
        assert code == 200
        code, html = self.request("/login.php", {
            "username": "ci-operator", "password": PASSWORD,
            "csrf": self.field(html, "csrf"),
        })
        assert code == 200 and 'name="accID"' in html

    def account(self, number, name, balance):
        code, html = self.request("/index.php")
        assert code == 200
        return self.request("/register.php", {
            "csrf": self.field(html, "csrf"), "accID": str(number),
            "name": name, "email": f"fictional-{number}@example.invalid",
            "balance": str(balance),
        })

    def transfer_fields(self, payer, payee, amount):
        code, html = self.request("/Transfer.php")
        assert code == 200
        return {"csrf": self.field(html, "csrf"),
                "transfer_nonce": self.field(html, "transfer_nonce"),
                "payerID": str(payer), "payeeID": str(payee), "amount": str(amount)}


class BankIntegration(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if (os.environ.get("DB_HOST"), os.environ.get("DB_NAME")) != ("127.0.0.1", "phase1_bank"):
            raise RuntimeError("Use the disposable local CI database phase1_bank only.")
        if os.environ.get("BANK_TEST_DISPOSABLE") != "1":
            raise RuntimeError("Explicit disposable database opt-in is required.")
        cls.session_dir = tempfile.TemporaryDirectory(prefix="bank-ci-")
        cls.addClassCleanup(cls.session_dir.cleanup)
        with socket.socket() as listener:
            listener.bind(("127.0.0.1", 0))
            port = listener.getsockname()[1]
        cls.base = f"http://127.0.0.1:{port}"
        password_hash = subprocess.check_output(
            [PHP, "-r", 'echo password_hash($argv[1], PASSWORD_DEFAULT);', PASSWORD],
            text=True,
        )
        cls.log = tempfile.TemporaryFile()
        cls.addClassCleanup(cls.log.close)
        cls.proc = subprocess.Popen(
            [PHP, "-d", "session.save_path=" + cls.session_dir.name,
             "-S", f"127.0.0.1:{port}", "router.php"], cwd=ROOT,
            env={**os.environ, "OPERATOR_USERNAME": "ci-operator",
                 "OPERATOR_PASSWORD_HASH": password_hash, "APP_HTTPS": "0",
                 "PHP_CLI_SERVER_WORKERS": "4"},
            stdout=cls.log, stderr=cls.log, start_new_session=True,
        )
        cls.addClassCleanup(cls.stop_server)
        deadline = time.monotonic() + 15
        while time.monotonic() < deadline:
            try:
                if Client(cls.base).request("/login.php")[0] == 200:
                    break
            except OSError:
                time.sleep(0.15)
        else:
            raise RuntimeError("PHP server did not start")

    @classmethod
    def stop_server(cls):
        try:
            os.killpg(cls.proc.pid, signal.SIGTERM)
        except ProcessLookupError:
            pass
        try:
            cls.proc.wait(timeout=5)
        except subprocess.TimeoutExpired:
            os.killpg(cls.proc.pid, signal.SIGKILL)
            cls.proc.wait(timeout=5)

    def balances(self, client):
        status, html = client.request("/ViewCustomers.php")
        self.assertEqual(status, 200)
        rows = TableRows(html).rows
        return {int(row[1]): decimal.Decimal(row[4]) for row in rows if len(row) == 5}

    def records(self, client):
        status, html = client.request("/RecordsPage.php")
        self.assertEqual(status, 200)
        return [row for row in TableRows(html).rows if len(row) == 7]

    def test_real_database_workflow(self):
        c = Client(self.base)
        self.assertIn("operator login", c.request("/ViewCustomers.php")[1])
        self.assertEqual(c.request("/capstonebank.sql")[0], 404)
        self.assertEqual(c.request("/.env.example")[0], 404)
        self.assertEqual(c.request("/fraud_model/model.json")[0], 404)
        self.assertIn("operator login", c.request("/FraudLab.php")[1])
        self.assertEqual(c.request("/login.php", {"username": "ci-operator", "password": PASSWORD})[0], 403)
        c.login()
        self.assertEqual(self.balances(c), {}, "Test DB must start empty")
        for number, name, amount in [(101, "Fictional Alice", 1000),
                                     (102, "Fictional Bob", 100),
                                     (103, "Fictional Carol", 100)]:
            status, html = c.account(number, name, amount)
            self.assertEqual(status, 200)
            self.assertIn("Demo account created.", html)
        self.assertIn("Account creation failed.", c.account(101, "Duplicate", 999)[1])
        self.assertEqual(self.balances(c), {101: 1000, 102: 100, 103: 100})
        form = c.transfer_fields(101, 102, 200)
        self.assertIn("Demo transfer completed.", c.request("/ResultPage.php", form)[1])
        self.assertEqual(self.balances(c), {101: 800, 102: 300, 103: 100})
        self.assertEqual(len(self.records(c)), 1)
        self.assertIn("Invalid or already submitted transfer.", c.request("/ResultPage.php", form)[1])
        self.assertIn("Insufficient balance.", c.request("/ResultPage.php", c.transfer_fields(101, 102, 801))[1])
        self.assertIn("Both accounts must exist.", c.request("/ResultPage.php", c.transfer_fields(101, 999, 10))[1])
        self.assertIn("Invalid or already submitted transfer.", c.request("/ResultPage.php", c.transfer_fields(101, 101, 10))[1])
        tampered = c.transfer_fields(101, 102, 5)
        tampered["csrf"] = "invalid"
        self.assertEqual(c.request("/ResultPage.php", tampered)[0], 403)
        self.assertEqual(self.balances(c), {101: 800, 102: 300, 103: 100})
        self.assertEqual(len(self.records(c)), 1)
        # The isolated CI trigger fails history insertion AFTER both balance
        # updates. Verify that the transaction rolls the updates back.
        self.assertIn("no partial transfer was recorded", c.request("/ResultPage.php", c.transfer_fields(101, 102, 13))[1])
        self.assertEqual(self.balances(c), {101: 800, 102: 300, 103: 100})
        self.assertEqual(len(self.records(c)), 1)
        # Separate logged-in sessions, real concurrent HTTP workers, one payer.
        other = Client(self.base)
        other.login()
        left = c.transfer_fields(101, 102, 600)
        right = other.transfer_fields(101, 103, 600)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            first = pool.submit(c.request, "/ResultPage.php", left)
            second = pool.submit(other.request, "/ResultPage.php", right)
            results = [first.result(), second.result()]
        self.assertTrue(all(code == 200 for code, _ in results))
        self.assertEqual(sum("Demo transfer completed." in h for _, h in results), 1)
        self.assertEqual(sum("Insufficient balance." in h for _, h in results), 1)
        balances = self.balances(c)
        self.assertEqual(balances[101], 200)
        self.assertEqual(sum(balances.values()), 1200)
        self.assertIn((balances[102], balances[103]), [(900, 100), (300, 700)])
        self.assertEqual(len(self.records(c)), 2)
        # Fraud review is an independent, read-only workflow.
        status, demo = c.request("/FraudLab.php")
        self.assertEqual(status, 200)
        self.assertIn("Fictional transactions", demo)
        self.assertIn("Review candidates", demo)
        self.assertIn("26", demo)
        selected = c.field(demo, "id")
        review = {"csrf": c.field(demo, "csrf"), "mode":"demo", "filter":"flagged",
                  "page":"1", "id":selected, "status":"Investigating", "note":"<script>fictional test</script>"}
        self.assertEqual(c.request("/FraudLab.php", {**review,"csrf":"bad"})[0], 403)
        status, updated = c.request("/FraudLab.php", review)
        self.assertEqual(status, 200)
        self.assertIn("Review saved for this session. Ledger unchanged.", updated)
        self.assertIn("&lt;script&gt;fictional test&lt;/script&gt;", updated)
        self.assertNotIn("<script>fictional test</script>", updated)
        status, ledger = c.request("/FraudLab.php?mode=ledger&filter=all")
        self.assertEqual(status, 200)
        self.assertIn("Read-only review", ledger)
        self.assertIn("TX-", ledger)
        self.assertNotIn("fictional test", ledger)
        self.assertEqual(self.balances(c), balances)
        self.assertEqual(len(self.records(c)), 2)
        csrf = c.field(c.request("/index.php")[1], "csrf")
        self.assertIn("operator login", c.request("/logout.php", {"csrf": csrf})[1])
        self.assertIn("operator login", c.request("/Transfer.php")[1])
        self.assertIn("operator login", c.request("/FraudLab.php")[1])


if __name__ == "__main__":
    unittest.main(verbosity=2)

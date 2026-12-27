# Financial Fraud Detection — Capstone Bank

An **educational banking ledger and fraud-review lab**, with a PHP/MySQL transfer simulator, a reproducible synthetic logistic-regression experiment, and an authenticated analyst dashboard.

Original banking application development credits: Rayan, Priyanshu and Mahesh. The independent fraud-analysis extension retains the original ledger and security controls. This is not real banking software; use fictional accounts and do not enter personal or financial data.

## What is implemented

- **Banking simulation:** fictional account registration, balances and atomic simulated money transfers. Prepared statements, deterministic row locks, nonce validation, CSRF checks, operator login and transactional rollback.
- **Fraud review:** prior-only feature extraction, logistic-regression scoring and read-only analysis of at most 2,000 recent ledger rows. The separate 26-row synthetic demo requires no database access after operator sign-in.
- **Investigation:** ranked review queue, factual evidence, status and analyst notes retained only in the current authenticated session. The model does not approve, deny or mutate transfers.
- **Reproducibility:** seeded synthetic data generation, disjoint payer groups, validation-selected thresholds, held-out evaluation and exported model parameters. PHP inference needs no Python service or model deserialization.
- **Validation:** Python model tests, PHP/Python numerical parity checks, and a disposable MySQL HTTP integration workflow.

## Local setup

- PHP 8.1+ with mysqli (mysqlnd), MySQL 8.0+ for the original ledger. Import `capstonebank.sql` into a **new, empty demo database** using a database administrator. Give the application user only SELECT, INSERT and UPDATE on that database. No schema extension is required for the review console. Never import old public customer dumps.
- Export the environment variables in `.env.example` in your shell or server secret configuration. PHP does not automatically read .env. Generate your operator password hash locally (PHP `password_hash`); use a unique long password and keep the hash out of Git.
- Start `php -S 127.0.0.1:8000 router.php`. Open <http://127.0.0.1:8000/login.php>. Sign in, then open **Fraud Review**. The synthetic lab works without querying MySQL; ledger mode requires the configured database.
- Keep the PHP development server on localhost. Do not expose to the internet. Remote use would require HTTPS, `APP_HTTPS=1`, a dedicated allowlisted public webroot, robust rate limiting and authorization. The single-operator MariaDB/MySQL ledger is for local use only. The separate hosted guest mode below deliberately does not ship the ledger endpoints or MySQL credentials.
- The router denies direct access to config, database schema, tests and model/data artifacts. For other servers, configure an equivalent explicit allowlist.

## Hosted guest application

The free-hosted application is the original PHP transaction review console with its existing server-side inference, not a browser rewrite. It loads the same 26 illustrative transactions and exported model. Visitors can append up to 30 preset fictional payments, compare score/threshold and prior transaction evidence, and save a preset analyst review. The model never modifies actual balances or initiates transfers. The full authenticated registration, transfer and MySQL ledger remain available locally.

```bash
docker build -t fraud-review .
docker run --rm -p 127.0.0.1:10000:10000 -e APP_HTTPS=0 -e FRAUD_SESSION_KEY="$(python -c 'import secrets; print(secrets.token_hex(32))')" fraud-review
```

Open http://127.0.0.1:10000. For Render, use the included free Docker Blueprint; it generates the signing key and enables Secure cookies. Do not publish a local ledger or disable the secure-cookie flag in production. Only the hosted index, CSS and health endpoint are inside the public Apache document root. The model artifacts and PHP analytics are internal; database endpoints and credentials are never included in the image.

The one-hour guest workspace is signed (not encrypted), HttpOnly, SameSite=Strict, and bounded in cookie size, with CSRF protection on state changes. It contains only fixed exercise identifiers and preset review indices, not personal information or secrets. No server-side session files, account creation, database, free-text inputs or durable history. Reset discards the current cookie; signed copies can be replayed until expiration, and simultaneous writes in the same browser may overwrite one another. This is not an authentication or durable audit system. The public instance can sleep/restart under the hosting plan. Do not enter any personal or financial data.

## Model experiment — measured on synthetic data only

`fraud_model/train.py` generates data using seeded fictional activity distributions and artificial compromise episodes. Features are calculated exclusively from preceding events of the same payer (amount, recent outgoing count, recipient novelty, amount relative to the prior mean, and lack of prior history). Transaction labels are never features.

| Group | Payer accounts | Transactions |
|---|---:|---:|
| Training | 350 | 16,335 |
| Validation | 150 | 7,008 |
| Holdout | 150 | 6,759 |

Preprocessing and logistic-regression parameters are fitted only on training data. Two operating points are chosen on validation accounts, then evaluated on the separate holdout (159 labelled fraud events, 2.35% prevalence).

| Holdout metric | Recall-first (dashboard) | Best validation F1 |
|---|---:|---:|
| Precision | 8.89% | 40.21% |
| Recall | 70.44% | 24.53% |
| F1 | 15.79% | 30.47% |
| False-positive rate | 17.39% | 0.88% |
| True positives | 112 | 39 |
| False positives | 1,148 | 58 |
| False negatives | 47 | 120 |
| True negatives | 5,452 | 6,542 |

Average precision is **0.2831** and ROC AUC is **0.8399** on the held-out fictional data. An always-legitimate classifier would have 97.65% accuracy and zero recall; accuracy is misleading for this imbalanced exercise. The recall-first operating point intentionally accepts a heavy investigator workload. No real transaction performance, calibrated probability, production deployment or fraud prevention claim is made.

The dashboard includes the chosen point and its confusion counts. Scores reflect the model's synthetic training distribution and are not real-world fraud probabilities. No automatic actions are taken. See [model card](docs/MODEL_CARD.md) and [investigation walkthrough](docs/INVESTIGATION.md).

## Reproduce and test

With Python 3.12:

```bash
python -m pip install -r fraud_model/requirements.txt
python fraud_model/train.py
python fraud_model/make_demo.py
python -m unittest discover -s fraud_model -p 'test_*.py' -v
php fraud_test.php
php security_test.php
php hosted_state_test.php
python hosted_integration_test.py
```

The JSON model and evaluation artifacts are versioned so PHP can score offline. `fraud_model/parity.json` contains the Python reference features and scores for all 26 illustrative demo events. The PHP parity test checks those values. The GitHub Actions workflow runs the Python reproduction, all PHP lint/helpers and the real PHP/MySQL registration, transfer, replay, rollback, concurrency and read-only fraud-review checks. The hosted workflow tests cookie integrity, expiry, bounded state, preset actions, isolation, server-side scoring, CSRF and denied private routes, then builds and tests the actual Docker image. The MySQL integration test deliberately requires a disposable database and test-only rollback trigger; do not use it against an existing schema.

## Limitations and privacy

- Training data is generated under stylized assumptions, not a real-world labelled dataset. Model scores and validation metrics cannot establish practical banking efficacy.
- The ledger-only window may truncate earlier payer history. Missing context and new recipient flags refer only to the available rows. The fixed model does not learn from real ledger events.
- Review status/notes are session-scoped and disappear at logout. Do not record real customer data. Existing transfer logic never consults the model.
- Historical secret cleanup and rotation must be verified independently before restoring public repository visibility. A clean current checkout does not prove that old secrets are invalid.

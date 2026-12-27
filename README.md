# Financial Fraud Detection — Capstone Bank

[![Integration tests](https://github.com/lakshyadevjani/Financial-Fraud-Detection-Lab/actions/workflows/phase1-integration.yml/badge.svg)](https://github.com/lakshyadevjani/Financial-Fraud-Detection-Lab/actions/workflows/phase1-integration.yml)

A **local educational banking ledger and fraud-review lab**, with a PHP/MySQL transfer simulator, a reproducible synthetic logistic-regression experiment, and an authenticated analyst dashboard.

Original banking application development credits: Rayan, Priyanshu and Mahesh. The independent fraud-analysis extension retains the original ledger and security controls. This repository is a clean publication snapshot of the tested project; legacy source history and private data are excluded. This is not real banking software; use fictional accounts and do not enter personal or financial data.

![Actual synthetic transaction review console](docs/dashboard.png)

*Screenshot rendered from the PHP synthetic lab; all transaction data is fictional.*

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
- Keep the PHP development server on localhost. Do not expose to the internet. Remote use would require HTTPS, `APP_HTTPS=1`, a dedicated allowlisted public webroot, robust rate limiting and authorization. The current single-operator lab is not internet-ready.
- The router denies direct access to config, database schema, tests and model/data artifacts. For other servers, configure an equivalent explicit allowlist.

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
```

The JSON model and evaluation artifacts are versioned so PHP can score offline. `fraud_model/parity.json` contains the Python reference features and scores for all 26 illustrative demo events. The PHP parity test checks those values. The GitHub Actions workflow runs the Python reproduction, all PHP lint/helpers and the real PHP/MySQL registration, transfer, replay, rollback, concurrency and read-only fraud-review checks. The integration test deliberately requires a disposable database and test-only rollback trigger; do not use it against an existing schema.

## Limitations and privacy

- Training data is generated under stylized assumptions, not a real-world labelled dataset. Model scores and validation metrics cannot establish practical banking efficacy.
- The ledger-only window may truncate earlier payer history. Missing context and new recipient flags refer only to the available rows. The fixed model does not learn from real ledger events.
- Review status/notes are session-scoped and disappear at logout. Do not record real customer data. Existing transfer logic never consults the model.
- This standalone publication excludes the old commits, database records, and legacy credential literals. The original historical repository is retained privately. Never reuse previously exposed credentials; rotate them in their issuing systems if they were used elsewhere.

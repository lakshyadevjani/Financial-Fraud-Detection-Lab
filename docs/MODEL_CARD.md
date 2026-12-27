# Logistic-regression fraud scoring experiment

## Intended use
Offline academic study of transaction prioritization and class imbalance. The model is not validated on real payment transactions, is not calibrated, and must never be used to make financial eligibility, payment or account decisions.

## Input and split
Seeded generator creates strictly fictional payer/recipient IDs, times and transfer amounts. Hidden synthetic compromise episodes produce overlapping behavior distributions; labels are not thresholds of feature values. No account names, emails, balances, credentials, or real transaction data are used. Training, validation, and held-out sets contain different payer groups; the dataset generator is stylized and cannot capture actual fraud patterns. Events are sorted by UTC time and transaction ID; each feature uses the current amount and previously observed events only.

Features:
- natural log of one plus current transfer amount
- log of one plus prior outgoing transactions in the preceding ten minutes
- whether recipient was not seen in available earlier payer history, if any
- log amount relative to prior outgoing mean
- indicator of no earlier outgoing history

Standardize on training only; fit logistic regression using sklearn. Validation selects recall-first threshold (maximum precision with at least 70% recall) plus an alternative that maximizes F1 on a fixed grid. Held-out accounts remain separate. Initial best-F1 evaluation exposed missed detections; the recall-first policy is reported alongside it, illustrating the different objective rather than hiding the original result.

## Results
Machine-readable results: `fraud_model/evaluation.json`. On the fictional 6,759-row holdout, the default operating point detects 112/159 labelled fraud events and flags 1,148 legitimate transactions. Precision is only 8.89%; false-positive rate 17.39%. The best-F1 alternative finds 39/159 with 58 false positives. Average precision 0.2831 vs 2.35% positive prevalence; ROC AUC 0.8399. This is evidence of a reproducible experiment, not production efficacy. A real deployment would need representative consented datasets, drift monitoring, calibration, out-of-time evaluation, transaction-cost analysis, human review, and independent security/compliance assessment.

## Inference
JSON coefficients, intercept, training mean and scale are exported without unsafe pickle loading. PHP computes exactly the same features and logistic transform. The source includes Python-generated reference vectors and tests for numerical parity, ties, window expiration, and future leakage. The latest 2,000 ledger events provide bounded context; no model training occurs on this data. The model does not participate in debit/credit authorization.

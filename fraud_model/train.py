"""Offline reproducible experiment on fictional transactions; no external datasets or services."""
from collections import defaultdict, deque
from datetime import datetime, timedelta, timezone
import json
import math
from pathlib import Path

import numpy as np
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (average_precision_score, confusion_matrix, f1_score,
                             precision_score, recall_score, roc_auc_score)
from sklearn.preprocessing import StandardScaler
import sklearn

ROOT = Path(__file__).resolve().parent
FEATURES = ["log_amount", "log_recent_outgoing", "new_recipient", "log_amount_vs_mean", "no_history"]


def generate(seed, accounts, account_offset):
    """Sample normal activity and rare fictional compromise episodes with overlapping behavior."""
    rng = np.random.default_rng(seed)
    rows = []
    start = datetime(2026, 1, 1, tzinfo=timezone.utc)
    for account in range(account_offset, account_offset + accounts):
        contacts = [account * 100 + k for k in range(1, 9)]
        baseline = float(rng.lognormal(7.6, 0.65))
        count = int(rng.integers(32, 61))
        episode = int(rng.integers(9, count - 6)) if rng.random() < .25 else -100
        episode_len = int(rng.integers(3, 7))
        seconds = int(rng.integers(0, 86400))
        for i in range(count):
            fraud = int(episode <= i < episode + episode_len)
            # Typical activity can also cluster, be large, or use previously unseen recipients.
            if fraud:
                gap = int(rng.integers(35, 280)) if rng.random() < .65 else int(rng.integers(600, 18000))
                multiplier = float(rng.lognormal(0.8, 1.0))
                new = rng.random() < .50
            else:
                gap = int(rng.integers(40, 450)) if rng.random() < .17 else int(rng.integers(900, 36000))
                multiplier = float(rng.lognormal(0.0, .8))
                if rng.random() < .06:
                    multiplier *= 3
                new = rng.random() < .15
            seconds += gap
            recipient = account * 100 + int(rng.integers(10, 80)) if new else int(rng.choice(contacts))
            amount = round(float(np.clip(baseline * multiplier, 1, 100000)), 2)
            rows.append({"sno": len(rows)+1, "payerAcc": account, "payeeAcc": recipient,
                         "amount": amount, "time": (start + timedelta(seconds=seconds)).strftime("%Y-%m-%d %H:%M:%S"),
                         "label": fraud})
    return rows


def features(rows):
    """Features use only preceding rows for the same payer; label never enters feature calculation."""
    result = []
    state = defaultdict(lambda: {"recent": deque(), "seen": set(), "count": 0, "total": 0.0})
    for row in sorted(rows, key=lambda r: (r["time"], r["sno"])):
        p = state[row["payerAcc"]]
        now = datetime.strptime(row["time"], "%Y-%m-%d %H:%M:%S").replace(tzinfo=timezone.utc).timestamp()
        while p["recent"] and now - p["recent"][0] > 600:
            p["recent"].popleft()
        amount = float(row["amount"])
        n = p["count"]
        mean = p["total"] / n if n else 0
        x = [math.log1p(amount), math.log1p(len(p["recent"])),
             float(n > 0 and row["payeeAcc"] not in p["seen"]),
             math.log1p(amount) - math.log1p(mean) if n else 0.0,
             float(n == 0)]
        result.append((row, x))
        p["recent"].append(now)
        p["seen"].add(row["payeeAcc"])
        p["count"] += 1
        p["total"] += amount
    return result


def matrix(rows):
    f = features(rows)
    return np.asarray([v for _, v in f]), np.asarray([r["label"] for r, _ in f])


def metrics(y, scores, threshold):
    pred = (scores >= threshold).astype(int)
    tn, fp, fn, tp = confusion_matrix(y, pred, labels=[0, 1]).ravel()
    return {"transactions": int(len(y)), "fraud_cases": int(y.sum()),
            "prevalence": round(float(y.mean()), 6),
            "threshold": round(float(threshold), 6),
            "precision": round(float(precision_score(y, pred, zero_division=0)), 6),
            "recall": round(float(recall_score(y, pred, zero_division=0)), 6),
            "f1": round(float(f1_score(y, pred, zero_division=0)), 6),
            "false_positive_rate": round(float(fp / (fp + tn)), 6),
            "average_precision": round(float(average_precision_score(y, scores)), 6),
            "roc_auc": round(float(roc_auc_score(y, scores)), 6),
            "accuracy": round(float((pred == y).mean()), 6),
            "all_negative_accuracy": round(float(1 - y.mean()), 6),
            "confusion": {"tn": int(tn), "fp": int(fp), "fn": int(fn), "tp": int(tp)}}


def train(output=ROOT):
    # Disjoint fictional payer groups. Validation selects the operating points.
    train_rows = generate(1201, 350, 1000)
    valid_rows = generate(1202, 150, 3000)
    test_rows = generate(1203, 150, 5000)
    x, y = matrix(train_rows)
    vx, vy = matrix(valid_rows)
    tx, ty = matrix(test_rows)
    scaler = StandardScaler().fit(x)
    classifier = LogisticRegression(max_iter=1000, random_state=42).fit(scaler.transform(x), y)
    val_scores = classifier.predict_proba(scaler.transform(vx))[:, 1]
    grid = np.linspace(0.02, 0.75, 148)
    f1_threshold = float(max(grid, key=lambda t: (f1_score(vy, val_scores >= t, zero_division=0), t)))
    # Analyst review prioritizes catching suspicious activity, not automatically blocking it.
    # Select the highest-precision validation point with at least 70% validation recall.
    recall_grid = np.linspace(.001, .75, 750)
    eligible = [float(t) for t in recall_grid if recall_score(vy, val_scores >= t, zero_division=0) >= .70]
    threshold = max(eligible, key=lambda t: (precision_score(vy, val_scores >= t, zero_division=0), t)) if eligible else 0.0
    test_scores = classifier.predict_proba(scaler.transform(tx))[:, 1]
    model = {"format_version": 1, "features": FEATURES, "mean": scaler.mean_.tolist(),
             "scale": scaler.scale_.tolist(), "coefficients": classifier.coef_[0].tolist(),
             "intercept": float(classifier.intercept_[0]), "threshold": threshold,
             "training_source": "fictional_simulation", "algorithm": "standardized logistic regression"}
    evaluation = {"dataset": "fictional transactions generated from seeded distributions",
                  "sklearn_version": sklearn.__version__, "train_accounts": 350, "validation_accounts": 150,
                  "test_accounts": 150, "training_rows": len(train_rows), "validation": metrics(vy, val_scores, threshold),
                  "holdout": metrics(ty, test_scores, threshold),
                  "alternative_f1": {"validation": metrics(vy, val_scores, f1_threshold), "holdout": metrics(ty, test_scores, f1_threshold)},
                  "threshold_selection": "Recall-first operating point: maximize validation precision subject to at least 70% validation recall. Also report validation-selected best-F1 alternative. No threshold is fitted to held-out labels.",
                  "limitations": "Synthetic distributions are not representative of real payment fraud. Scores are not calibrated real-world probabilities."}
    output.mkdir(parents=True, exist_ok=True)
    for name, value in [("model.json", model), ("evaluation.json", evaluation)]:
        (output / name).write_text(json.dumps(value, indent=2, allow_nan=False) + "\n", encoding="utf-8")
    return model, evaluation


def reference_score(model, x):
    z = model["intercept"] + sum(c * (v - m) / s for c, v, m, s in zip(
        model["coefficients"], x, model["mean"], model["scale"]))
    return 1 / (1 + math.exp(-z))


if __name__ == "__main__":
    _, evaluation = train()
    print(json.dumps(evaluation, indent=2))

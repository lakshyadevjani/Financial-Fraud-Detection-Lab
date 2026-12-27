"""Fictional transaction timeline and cross-language score parity vectors."""
from datetime import datetime, timedelta
import json
from pathlib import Path
from train import ROOT, features, reference_score

rows = []
base = datetime(2026, 1, 12, 9, 0)


def event(payer, payee, amount, minutes, label=0):
    rows.append({"sno":len(rows)+1, "payerAcc":payer, "payeeAcc":payee, "amount":amount,
                 "time":(base+timedelta(minutes=minutes)).strftime("%Y-%m-%d %H:%M:%S"), "label":label})


# Two normal fictional customers, plus a synthetic suspicious burst for one account.
for i, amount in enumerate((950, 1300, 800, 1200, 1700, 1250, 990, 1100)):
    event(201, 301 + i % 2, amount, i * 48)
for i, amount in enumerate((2200, 1600, 3100, 1750, 2800, 1950)):
    event(202, 304 + i % 2, amount, i * 57 + 4)
for i, amount in enumerate((8200, 3800, 6650, 1700, 9200)):
    event(201, 330+i, amount, 400+i*1.3, 1)
# Benign clusters and unusual large legitimate activity are intentionally included.
for i, amount in enumerate((1800, 2100, 7500, 2000)):
    event(202, 304 if i<2 else 345, amount, 410+i*1.7)
event(203, 306, 1900, 415)
event(203, 307, 2200, 460)
event(201, 302, 1250, 500)
rows.sort(key=lambda r:(r["time"],r["sno"]))
model=json.loads((ROOT/"model.json").read_text())
parity=[{"id":row["sno"],"features":x,"score":reference_score(model,x)} for row,x in features(rows)]
for name, data in (("demo.json",rows),("parity.json",parity)):
    (ROOT/name).write_text(json.dumps(data,indent=2)+"\n",encoding="utf-8")

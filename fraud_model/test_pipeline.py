import json
import math
import tempfile
import unittest
from collections import Counter
from pathlib import Path

from train import ROOT, FEATURES, features, generate, reference_score, train


class FraudModelTests(unittest.TestCase):
    def test_synthetic_generator_repeatable_and_disjoint(self):
        a = generate(7, 12, 100)
        b = generate(8, 12, 500)
        self.assertEqual(a, generate(7, 12, 100))
        self.assertTrue({r["payerAcc"] for r in a}.isdisjoint(r["payerAcc"] for r in b))
        self.assertIn(0, {r["label"] for r in a})
        self.assertTrue(all(r["payerAcc"] != r["payeeAcc"] and r["amount"] > 0 for r in a))

    def test_features_prior_only_and_tie_break(self):
        rows = [{"sno":1,"payerAcc":1,"payeeAcc":2,"amount":100,"time":"2026-01-01 09:00:00","label":0},
                {"sno":2,"payerAcc":1,"payeeAcc":3,"amount":300,"time":"2026-01-01 09:00:00","label":1},
                {"sno":3,"payerAcc":1,"payeeAcc":2,"amount":200,"time":"2026-01-01 09:10:01","label":0}]
        f=features(list(reversed(rows)))
        self.assertEqual([r["sno"] for r,x in f],[1,2,3])
        self.assertEqual(f[0][1][1:],[0,0,0,1])
        self.assertAlmostEqual(f[1][1][1],math.log1p(1))
        self.assertEqual(f[1][1][2],1)
        self.assertAlmostEqual(f[1][1][3],math.log1p(300)-math.log1p(100))
        self.assertEqual(f[2][1][1],0)
        self.assertEqual(f[2][1][2],0)
        no_labels=[{k:v for k,v in r.items() if k!="label"} for r in rows]
        self.assertEqual([x for r,x in features(no_labels)],[x for r,x in f])
        self.assertEqual(features(rows[:2]),f[:2])

    def test_fixture_python_reference(self):
        model=json.loads((ROOT/"model.json").read_text())
        demo=json.loads((ROOT/"demo.json").read_text())
        parity={r["id"]:r for r in json.loads((ROOT/"parity.json").read_text())}
        self.assertEqual(model["features"],FEATURES)
        self.assertEqual(len(demo),26)
        self.assertTrue({0,1}<={r["label"] for r in demo})
        for row,x in features(demo):
            expected=parity[row["sno"]]
            self.assertEqual(x,expected["features"])
            self.assertAlmostEqual(reference_score(model,x),expected["score"],places=12)

    def test_metrics_consistency(self):
        evaluation=json.loads((ROOT/"evaluation.json").read_text())
        holdout=evaluation["holdout"]
        tn,fp,fn,tp=(holdout["confusion"][key] for key in ("tn","fp","fn","tp"))
        self.assertEqual(tn+fp+fn+tp,holdout["transactions"])
        self.assertEqual(tp+fn,holdout["fraud_cases"])
        self.assertAlmostEqual(tp/(tp+fn),holdout["recall"],places=5)
        self.assertAlmostEqual(tp/(tp+fp),holdout["precision"],places=5)
        self.assertAlmostEqual(fp/(tn+fp),holdout["false_positive_rate"],places=5)
        self.assertGreaterEqual(evaluation["validation"]["recall"],.70)

    def test_export_reproducible(self):
        expected=json.loads((ROOT/"model.json").read_text())
        actual_eval=json.loads((ROOT/"evaluation.json").read_text())
        with tempfile.TemporaryDirectory() as path:
            model,evaluation=train(Path(path))
        for key in ("mean","scale","coefficients"):
            for a,b in zip(model[key],expected[key]):
                self.assertAlmostEqual(a,b,places=7)
        self.assertAlmostEqual(model["intercept"],expected["intercept"],places=7)
        self.assertAlmostEqual(model["threshold"],expected["threshold"],places=8)
        self.assertEqual(evaluation["holdout"]["confusion"],actual_eval["holdout"]["confusion"])


if __name__=="__main__":
    unittest.main()

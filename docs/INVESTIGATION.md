# Demonstration: transaction triage

1. Launch the local PHP lab and sign in as its operator.
2. Select Fraud Review → Synthetic lab. The 26 transactions are fictional; five are labelled simulated fraudulent activity, and legitimate activity includes atypical behavior.
3. Select a review candidate. Inspect the model score and threshold, prior outgoing frequency, recipient novelty and prior amount mean. Separate observable evidence from suspicion.
4. Change the status to Investigating and add a fictional note about verifying authorization and expected activity. Save and reload. Review notes are session-only.
5. Switch to All transactions; compare legitimate and fraudulent scenario labels. The fixture is an illustrative walkthrough, not the held-out benchmark.
6. In a configured disposable ledger, make a fictional transfer through the original flow. Switch to Local ledger mode. The review is read-only and does not affect account balances or history.
7. Review the holdout confusion counts. Discuss the trade-off between missed fraud and false positives. Never claim that a flag means proven fraud.

No real activity is initiated by the model or synthetic generator.

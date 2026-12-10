# -*- coding: utf-8 -*-
"""
Threshold-independent comparison of TF-IDF, SBERT and the Hybrid
(pre-deployment defense, panel recommendations 22-23: evaluate the three
approaches with the same, consistent metrics).

Why: Precision/Recall/F1/Accuracy in results_pooled.json are all measured
at one cutoff (the production 60%). The three methods put their scores on
different scales (TF-IDF cosine is much lower for paraphrases), so a single
cutoff can make one method look worse only because of where the line sits.
The two metrics below judge only how well each method RANKS duplicates above
non-duplicates, so every method is judged on equal terms and no threshold is
chosen or tuned from this data (see the overfitting note in README.md):

  ROC-AUC            probability that a random duplicate pair scores higher
                     than a random non-duplicate pair (ties count half);
                     0.5 = chance, 1.0 = perfect ranking. Computed as the
                     Mann-Whitney U statistic (Hanley & McNeil).
  Average Precision  area under the precision-recall curve (step-wise, as in
                     scikit-learn's average_precision_score); suited to sets
                     with fewer positives than negatives (15 vs 32 here).

Also reported, per method: the duplicate/non-duplicate score ranges, the
margin between the lowest duplicate and the highest hard negative, and that
margin divided by the standard deviation of all 47 scores (a scale-free
margin, so methods with compressed score ranges such as TF-IDF are compared
fairly).

Input: the per-pair scores in results_pooled.json, which run_pooled_metrics.py
produced with the production functions from ../main.py. Nothing is
re-scored here. Output: results_threshold_free.json.
"""
import json
import os
import statistics

HERE = os.path.dirname(os.path.abspath(__file__))
pooled = json.load(open(os.path.join(HERE, "results_pooled.json"), encoding="utf-8"))


def roc_auc(pos, neg):
    wins = 0.0
    for p in pos:
        for n in neg:
            wins += 1.0 if p > n else 0.5 if p == n else 0.0
    return wins / (len(pos) * len(neg))


def average_precision(rows):
    # Rank by score, high to low; AP = mean precision at the rank of each duplicate.
    ranked = sorted(rows, key=lambda r: r["score"], reverse=True)
    total_pos = sum(1 for r in rows if r["label"] == "duplicate")
    hits, ap = 0, 0.0
    for i, r in enumerate(ranked, start=1):
        if r["label"] == "duplicate":
            hits += 1
            ap += hits / i
    return ap / total_pos if total_pos else None


out = {"n_pairs": pooled["n_pairs"], "source": "results_pooled.json", "methods": {}}
for name, m in pooled["methods"].items():
    rows = m["rows"]
    dup = [r["score"] for r in rows if r["label"] == "duplicate"]
    neg = [r["score"] for r in rows if r["label"] != "duplicate"]
    hard = [r["score"] for r in rows if r["label"] == "hard_negative"]
    out["methods"][name] = {
        "roc_auc": round(roc_auc(dup, neg), 4),
        "roc_auc_vs_hard_negatives": round(roc_auc(dup, hard), 4),
        "average_precision": round(average_precision(rows), 4),
        "duplicate_scores": {"min": min(dup), "max": max(dup), "mean": round(sum(dup) / len(dup), 2)},
        "non_duplicate_scores": {"min": min(neg), "max": max(neg), "mean": round(sum(neg) / len(neg), 2)},
        "hard_negative_max": max(hard),
        "margin_lowest_duplicate_minus_highest_hard_negative": round(min(dup) - max(hard), 2),
        "standardized_margin": round((min(dup) - max(hard)) / statistics.pstdev(dup + neg), 3),
    }

json.dump(out, open(os.path.join(HERE, "results_threshold_free.json"), "w", encoding="utf-8"), indent=2)

print(f"{'Method':8} {'ROC-AUC':>8} {'AUC vs hard':>12} {'Avg Prec':>9} {'Dup min':>8} {'Hard max':>9} {'Margin':>7} {'Std. margin':>12}")
for name, r in out["methods"].items():
    print(f"{name:8} {r['roc_auc']:8.3f} {r['roc_auc_vs_hard_negatives']:12.3f} {r['average_precision']:9.3f} "
          f"{r['duplicate_scores']['min']:8.1f} {r['hard_negative_max']:9.1f} "
          f"{r['margin_lowest_duplicate_minus_highest_hard_negative']:7.1f} {r['standardized_margin']:12.3f}")

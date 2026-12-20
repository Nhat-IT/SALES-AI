#!/usr/bin/env python3
"""RandomForestRegressor + 7-day MA / weekly-seasonality baselines.

Reads JSON exported by tools/ai_export.php, writes JSON for ai_import.php.
RandomForest is only selected when holdout MAE is strictly better than both baselines.
"""
import argparse
import json
import math
from datetime import date, timedelta
from pathlib import Path


def moving(history, horizon):
    values = list(map(float, history))
    result = []
    for _ in range(horizon):
        p = max(0.0, sum(values[-7:]) / 7)
        result.append(p)
        values.append(p)
    return result


def weekly(history, horizon):
    values = list(map(float, history))
    result = []
    for _ in range(horizon):
        p = max(0.0, values[-7])
        result.append(p)
        values.append(p)
    return result


def mae(pred, actual):
    n = len(actual)
    if n == 0:
        return float('inf')
    return sum(abs(a - b) for a, b in zip(pred, actual)) / n


def wape(pred, actual):
    denom = sum(actual)
    if denom <= 0:
        return None
    return sum(abs(a - b) for a, b in zip(pred, actual)) / denom


def features(values, target_index, first_day):
    lag = [values[target_index - d] for d in range(1, 8)]
    weekday = (first_day + timedelta(days=target_index)).weekday()
    return lag + [values[target_index - 14], sum(lag) / 7,
                  sum(values[target_index - 28:target_index]) / 28,
                  weekday, int(weekday >= 5)]


def fit_forest(values, first_day):
    from sklearn.ensemble import RandomForestRegressor
    X, y = [], []
    for i in range(28, len(values)):
        X.append(features(values, i, first_day))
        y.append(values[i])
    if len(X) < 28:
        raise ValueError('Not enough training windows')
    model = RandomForestRegressor(n_estimators=48, max_depth=9,
                                   min_samples_leaf=2, random_state=42, n_jobs=1)
    model.fit(X, y)
    return model


def rf_predict(model, history, horizon, first_day):
    seq = list(map(float, history))
    predictions = []
    for _ in range(horizon):
        p = max(0., float(model.predict([features(seq, len(seq), first_day)])[0]))
        predictions.append(p)
        seq.append(p)
    return predictions


def choose_model(history, first_day, horizon):
    train = history[:-14]
    test = history[-14:]
    models = {'MovingAverage7': moving, 'WeeklySeasonal7': weekly}
    forecasts = {k: fn(train, 14) for k, fn in models.items()}
    scores = {k: mae(pred, test) for k, pred in forecasts.items()}
    wapes = {k: wape(pred, test) for k, pred in forecasts.items()}
    train_days = len(train)
    positive_days = sum(v > 0 for v in train)
    use_rf = train_days >= 70 and positive_days >= 21
    if use_rf:
        try:
            model = fit_forest(train, first_day)
            predictions = rf_predict(model, train, 14, first_day)
            scores['RandomForestRegressor'] = mae(predictions, test)
            wapes['RandomForestRegressor'] = wape(predictions, test)
        except (ValueError, ImportError):
            use_rf = False
    # Prefer baseline on MAE ties; RF only if strictly better.
    winner = min(scores, key=lambda k: (scores[k], 0 if k == 'MovingAverage7' else 1 if k == 'WeeklySeasonal7' else 2))
    if winner == 'RandomForestRegressor':
        model = fit_forest(history, first_day)
        future = rf_predict(model, history, horizon, first_day)
    else:
        future = models[winner](history, horizon)
    return {
        'model': winner,
        'mae': round(scores[winner], 4),
        'wape': None if wapes[winner] is None else round(wapes[winner], 4),
        'daily': [round(max(0., p), 2) for p in future],
        'scores': {k: round(v, 4) for k, v in scores.items()},
        'wapes': {k: (None if v is None else round(v, 4)) for k, v in wapes.items()},
        'rf_eligible': bool(use_rf and 'RandomForestRegressor' in scores),
        'train_days': train_days,
        'positive_days': positive_days,
    }


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('input_file')
    parser.add_argument('output_file')
    parser.add_argument('--limit', type=int, default=150, help='Top products by historical sales (0=all)')
    args = parser.parse_args()
    data = json.loads(Path(args.input_file).read_text(encoding='utf-8'))
    if data.get('schema') != 'sales-ai-ai-v1' or not isinstance(data.get('items'), list):
        raise SystemExit('Invalid export schema')
    first = date.fromisoformat(data['first_date'])
    forecast_date = date.fromisoformat(data['forecast_date'])
    if forecast_date != first + timedelta(days=180):
        raise SystemExit('Dates do not match the training series')
    items = data['items']
    items.sort(key=lambda r: sum(r['series']), reverse=True)
    if args.limit > 0:
        items = items[:args.limit]
    results = []
    skipped = 0
    for p in items:
        values = [float(x) for x in p['series']]
        if len(values) != 180 or not all(math.isfinite(x) and x >= 0 for x in values):
            skipped += 1
            continue
        if sum(values) <= 0:
            skipped += 1
            continue
        chosen = choose_model(values, first, 30)
        results.append({
            'product_id': int(p['product_id']),
            'model_name': chosen['model'],
            'evaluation_metric': chosen['mae'],
            'wape': chosen['wape'],
            'validation_mae': chosen['scores'],
            'validation_wape': chosen['wapes'],
            'daily': chosen['daily'],
            'rf_eligible': chosen['rf_eligible'],
            'train_days': chosen['train_days'],
            'positive_days': chosen['positive_days'],
        })
    output = {
        'schema': 'sales-ai-ai-results-v1',
        'store_id': int(data['store_id']),
        'forecast_date': forecast_date.isoformat(),
        'items': results,
        'skipped': skipped,
    }
    Path(args.output_file).write_text(json.dumps(output, ensure_ascii=False, indent=2), encoding='utf-8')
    print('Trained', len(results), 'products; skipped', skipped, '; models:',
          {name: sum(p['model_name'] == name for p in results)
           for name in ['RandomForestRegressor', 'MovingAverage7', 'WeeklySeasonal7']})


if __name__ == '__main__':
    main()

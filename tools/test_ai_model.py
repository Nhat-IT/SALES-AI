"""Deterministic offline regression tests for SALES AI forecasting models."""
from datetime import date
import json
from pathlib import Path
import subprocess
import sys
import tempfile
from train_ai_forecasts import moving, weekly, choose_model, features


def main():
    weekly_series = [20.0 if i % 7 in (5, 6) else 10.0 for i in range(180)]
    assert weekly(weekly_series[:-14], 14) == [20.0 if (166 + i) % 7 in (5, 6) else 10.0 for i in range(14)]
    chosen = choose_model(weekly_series, date(2026, 1, 1), 30)
    assert chosen['model'] in ('MovingAverage7', 'WeeklySeasonal7', 'RandomForestRegressor')
    assert chosen['mae'] >= 0 and len(chosen['daily']) == 30 and all(x >= 0 for x in chosen['daily'])
    assert 'MovingAverage7' in chosen['scores'] and 'WeeklySeasonal7' in chosen['scores']
    assert chosen['model'] == 'WeeklySeasonal7' and chosen['mae'] == 0.0

    sparse = [0.0] * 180
    sparse[::30] = [4.0] * 6
    chosen2 = choose_model(sparse, date(2026, 1, 1), 30)
    assert chosen2['model'] in ('MovingAverage7', 'WeeklySeasonal7')
    assert chosen2['rf_eligible'] is False
    assert len(chosen2['daily']) == 30 and chosen2['mae'] >= 0

    f = features(weekly_series, 40, date(2026, 1, 1))
    assert len(f) == 12 and all(isinstance(x, (int, float)) for x in f)
    with tempfile.TemporaryDirectory() as tmp:
        input_path = Path(tmp) / 'input.json'
        output_path = Path(tmp) / 'output.json'
        weekly_item = [20.0 if i % 7 in (5, 6) else 10.0 for i in range(180)]
        input_path.write_text(json.dumps({
            'schema': 'sales-ai-ai-v1', 'store_id': 1,
            'first_date': '2026-01-01', 'forecast_date': '2026-06-30',
            'items': [{'product_id': n, 'series': [0] * n} for n in (45, 179, 181)]
                     + [{'product_id': 180, 'series': weekly_item}],
        }), encoding='utf-8')
        subprocess.run([sys.executable, str(Path(__file__).with_name('train_ai_forecasts.py')),
                        str(input_path), str(output_path), '--limit', '0'], check=True)
        output = json.loads(output_path.read_text(encoding='utf-8'))
        assert [item['product_id'] for item in output['items']] == [180]
        assert output['items'][0]['model_name'] == 'WeeklySeasonal7'
        assert output['skipped'] == 3
    print('PASS: weekly seasonality, holdout MAE selection, sparse-data fallback, 30-day horizon, feature shape, series length.')


if __name__ == '__main__':
    main()

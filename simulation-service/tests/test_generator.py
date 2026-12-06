import pytest
from app.schemas.line import GrandConfig
from app.simulation.generator import (
    all_feasible_staffings,
    generate_dataset,
    rows_to_features_targets,
    simulate_one,
)


def test_feasible_staffings_count():
    cfg = GrandConfig.butter_bun_default()
    staffs = all_feasible_staffings(cfg)
    assert len(staffs) == 6300


def test_cost_exact_vs_table6():
    """Cost = 300*sum(xl) + sum(xm*CMdaily) exact per verification script."""
    cfg = GrandConfig.butter_bun_default()
    table6 = [
        ((2, 2, 3, 3, 7, 4), (2, 2, 0, 0, 0, 4), 7260),
        ((1, 1, 1, 6, 8, 5), (1, 1, 0, 0, 0, 5), 7530),
        ((3, 2, 2, 8, 8, 3), (3, 2, 0, 0, 0, 3), 8690),
        ((1, 2, 2, 10, 9, 5), (1, 2, 0, 0, 0, 5), 9730),
    ]
    for xl, xm, tc in table6:
        row = simulate_one(cfg, list(xl), list(xm), 1000)
        assert int(row.cost) == tc


def test_dataset_shapes():
    cfg = GrandConfig.butter_bun_default()
    rows = generate_dataset(cfg, n_samples=200, seed=0)
    X, y = rows_to_features_targets(rows)
    assert X.shape == (200, 12)
    assert y.shape == (200, 3)
    # yield positive, toper positive, cost positive
    assert (y[:, 0] > 0).all()
    assert (y[:, 1] > 0).all()
    assert (y[:, 2] > 0).all()

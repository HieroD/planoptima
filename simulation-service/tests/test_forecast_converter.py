from app.forecasting.converter import (
    to_target_deterministic,
    to_target_risk,
    compute_e_alpha,
    disaggregate_weekly_to_daily,
)
import numpy as np


def test_deterministic_Qstar():
    # Eq 2.37 illustration
    assert to_target_deterministic(652, S=0, I=50) == 602
    assert to_target_deterministic(652, S=0, I=0) == 652
    assert to_target_deterministic(-10, S=0, I=0) == 0


def test_risk_batch_illustration_700():
    # Docs illustration: Dhat 652 + e 90 - I 50 batch 20 -> 700
    # Q* = b*ceil((652+90-50)/20) =20*ceil(34.6)=700
    Dhat = 652
    e = 90
    I = 50
    b = 20
    assert to_target_risk(Dhat, e, I, b) == 700


def test_e_alpha_quantile():
    resid = np.array([10, -5, 20, 30, -10, 5, 15, 25, 0, 8], dtype=float)
    e90 = compute_e_alpha(resid, alpha=0.9)
    # 90% quantile should be around 25-30
    assert e90 > 20


def test_disaggregate():
    Dhat_week = 700
    pi_day = {str(i): 1.0 / 7.0 for i in range(7)}
    daily = disaggregate_weekly_to_daily(Dhat_week, pi_day)
    total = sum(daily.values())
    assert abs(total - 700) < 1e-6

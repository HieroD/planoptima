from __future__ import annotations
from typing import List, Literal
from pydantic import BaseModel, Field, model_validator


class ProcessParams(BaseModel):
    rho: float = Field(gt=0, description="Processing rate per manufacturing resource")
    alpha: int = Field(ge=1, description="Input quantity")
    beta: int = Field(ge=1, description="Output quantity")
    tau_ut: int = Field(ge=0, le=1, description="Transfer type selector in unit")
    tau_bt: int = Field(ge=0, le=1, description="Transfer type selector in batch")
    t_ut: float = Field(ge=0, description="Unit transfer time (seconds)")
    t_bt: float = Field(ge=0, description="Batch transfer time (seconds)")
    t_set: float = Field(ge=0, description="Setup time of process")
    Mmax: int = Field(ge=0)
    Mmin: int = Field(ge=0)
    Mlabor: int = Field(ge=0, description="Number of machines per worker (eq 12)")
    Lmax: int = Field(ge=0)
    Lmin: int = Field(ge=0)
    Lm: int = Field(ge=0, description="Number of workers per machine (eq 11)")
    Omega_l: int = Field(ge=0, le=1)
    Omega_lom: int = Field(ge=0, le=1)
    Omega_lmi: int = Field(ge=0, le=1)
    CMdaily: float = Field(ge=0, description="Machine operating cost per day")

    @model_validator(mode="after")
    def _check_selectors_and_bounds(self):
        if self.Mmin > self.Mmax:
            raise ValueError(f"Mmin {self.Mmin} > Mmax {self.Mmax}")
        if self.Lmin > self.Lmax:
            raise ValueError(f"Lmin {self.Lmin} > Lmax {self.Lmax}")
        s = self.Omega_l + self.Omega_lom + self.Omega_lmi
        if s != 1:
            raise ValueError(
                f"Exactly one of Omega_l/lom/lmi must be 1, got l={self.Omega_l} lom={self.Omega_lom} lmi={self.Omega_lmi}"
            )
        return self


class GrandConfig(BaseModel):
    """Paper Table 5 plus paper eq assumptions."""

    name: str = Field(default="butter-bun-line", min_length=1)
    processes: List[ProcessParams] = Field(min_length=1, max_length=20)
    CLdaily: float = Field(default=300.0, ge=0, description="Labor wage per person per day")
    Tmax: float = Field(default=18.0, gt=0, description="Maximum daily operation hours")
    Rmin: int = Field(default=500, ge=0, description="Minimum input material at first process")
    Rmax: int = Field(default=5000, ge=0, description="Maximum input material at first process")
    # Training knobs (approach B: same grid as paper, but exposed)
    train_n_samples: int = Field(default=1000, ge=100, le=100000)
    train_splits: List[float] = Field(default=[0.25, 0.5, 0.75])

    @model_validator(mode="after")
    def _check_rmin_rmax(self):
        if self.Rmin > self.Rmax:
            raise ValueError(f"Rmin {self.Rmin} > Rmax {self.Rmax}")
        for v in self.train_splits:
            if not (0 < v < 1):
                raise ValueError(f"train_split {v} must be in (0,1)")
        return self

    @classmethod
    def butter_bun_default(cls) -> "GrandConfig":
        """Paper Table 5 defaults, R range tuned to match paper yields 2054-3367."""
        procs = [
            ProcessParams(rho=3200, alpha=7, beta=91, tau_ut=0, tau_bt=1, t_ut=0, t_bt=1, t_set=0.1,
                          Mmax=3, Mmin=1, Mlabor=0, Lmax=3, Lmin=1, Lm=1, Omega_l=0, Omega_lom=1, Omega_lmi=0, CMdaily=80),
            ProcessParams(rho=2000, alpha=1, beta=1, tau_ut=1, tau_bt=0, t_ut=0.1, t_bt=0, t_set=0,
                          Mmax=2, Mmin=1, Mlabor=1, Lmax=3, Lmin=1, Lm=0, Omega_l=0, Omega_lom=0, Omega_lmi=1, CMdaily=100),
            ProcessParams(rho=5000, alpha=1, beta=1, tau_ut=1, tau_bt=0, t_ut=0.1, t_bt=0, t_set=0,
                          Mmax=0, Mmin=0, Mlabor=0, Lmax=3, Lmin=1, Lm=0, Omega_l=1, Omega_lom=0, Omega_lmi=0, CMdaily=0),
            ProcessParams(rho=2000, alpha=1, beta=1, tau_ut=1, tau_bt=0, t_ut=0.1, t_bt=0, t_set=0,
                          Mmax=0, Mmin=0, Mlabor=0, Lmax=12, Lmin=3, Lm=0, Omega_l=1, Omega_lom=0, Omega_lmi=0, CMdaily=0),
            ProcessParams(rho=2800, alpha=1, beta=1, tau_ut=1, tau_bt=0, t_ut=0.1, t_bt=0, t_set=0,
                          Mmax=0, Mmin=0, Mlabor=0, Lmax=10, Lmin=4, Lm=0, Omega_l=1, Omega_lom=0, Omega_lmi=0, CMdaily=0),
            ProcessParams(rho=1200, alpha=6, beta=1, tau_ut=0, tau_bt=1, t_ut=0, t_bt=1, t_set=0,
                          Mmax=5, Mmin=1, Mlabor=0, Lmax=5, Lmin=1, Lm=1, Omega_l=0, Omega_lom=1, Omega_lmi=0, CMdaily=150),
        ]
        # Paper Table 4 yields 2054-3367 correspond to U1 ~ 948-1554 loaves.
        # Use 900-1700 to cover with jitter; fixed mid for training learnability.
        return cls(processes=procs, Rmin=900, Rmax=1700)


class TrainResult(BaseModel):
    split: float
    mse: float
    mae: float
    r2: float
    best_params: dict


class TrainResponse(BaseModel):
    line_id: str
    n_samples: int
    splits: List[TrainResult]
    avg_mse: float
    avg_mae: float
    avg_r2: float
    note: str = ""


class PlanRequest(BaseModel):
    target_yield: int | None = Field(default=None, gt=0, description="Desired daily production in bags")
    target_source: Literal["manual", "forecast"] = Field(default="manual", description="Source of target")
    forecast_id: str | None = None
    S: float = Field(default=0, ge=0, description="Buffer stock")
    I: float = Field(default=0, ge=0, description="Sellable inventory")
    batch: int | None = Field(default=None, ge=1, description="Batch size b")
    alpha: float = Field(default=0.9, gt=0, lt=1, description="Quantile for e_alpha")
    manual_reason: str | None = Field(default=None, description="Reason for manual override audit")
    forecast_horizon: int | None = Field(default=None, gt=0, le=365, description="Horizon for forecast conversion")


class PlanResponse(BaseModel):
    line_id: str
    target_yield: int
    result_yield: int
    gap: int
    toper: float
    cost: float
    xl: List[int]
    xm: List[int]
    Lact: int
    Mact: int
    ann_predicted_yield: float
    ann_predicted_toper: float
    fitness_history: List[float] = []

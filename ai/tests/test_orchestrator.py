"""Headline + guard tests for the protocol-to-publication orchestrator FSM
(ADR-0020 Phase 5). These are the dry-run regression assertions: the FSM is
exercised against a fake Laravel API (no live darkstar / no production DB), so
they prove the gate-halting logic deterministically and offline.
"""

from __future__ import annotations

from typing import Any, Optional

import pytest

from app.orchestrator.guards import GateBlocked, GateGuard, LedgerUnavailable, UnknownAction
from app.routers.orchestrator import OrchestrateRequest, run_orchestration
from app.orchestrator.state_machine import StudyOrchestrator
from app.orchestrator.tools import OrchestratorTools


class FakeApi:
    """Records calls and returns a canned gate ledger for the /gates endpoints."""

    def __init__(self, gates: list[dict], gating_enabled: bool = True) -> None:
        self._gates = gates
        self._gating = gating_enabled
        self.calls: list[tuple[str, str]] = []

    async def call(
        self,
        method: str,
        path: str,
        auth_token: str,
        data: Optional[dict[str, Any]] = None,
        timeout: float = 60.0,
    ) -> dict[str, Any]:
        self.calls.append((method, path))
        if path.endswith("/gates"):
            return {
                "success": True,
                "status": 200,
                "data": {"data": self._gates, "gating_enabled": self._gating},
            }
        if path.endswith("/gates/evaluate"):
            return {"success": True, "status": 200, "data": {"data": self._gates, "message": "ok"}}
        return {"success": True, "status": 202, "data": {}}


def _gate(stage: str, status: str, reasons: Optional[list[str]] = None) -> dict:
    return {"stage": stage, "status": status, "metrics_json": {"reasons": reasons or []}}


# Study 114: characterization/DQ pass, but the propensity-score model is fully
# separated (AUC ~ 1, equipoise ~ 0) so the study-diagnostics gate fails.
STUDY_114_GATES = [
    _gate("design", "passed"),
    _gate("phenotype", "passed"),
    _gate("cohort_diagnostics", "passed"),
    _gate("data_quality", "passed"),
    _gate("study_diagnostics", "failed", ["ps_auc 0.99 exceeds 0.80", "equipoise 0.01 below 0.30"]),
    _gate("estimation_calibration", "pending"),
    _gate("publication", "pending"),
]


async def test_study_114_halts_at_s5_with_estimates_blinded():
    """The headline ADR-0020 acceptance: the orchestrator advances through S1-S4,
    halts at S5 on the separation failure, keeps estimates blinded, proposes an
    active comparator, and never reaches estimation/publication."""
    api = FakeApi(STUDY_114_GATES)
    orch = StudyOrchestrator(OrchestratorTools(api, "scoped-token", "hypertension-v3"))

    result = await orch.run()

    assert result.halted_at == "study_diagnostics"
    assert result.advanced_to == "data_quality"
    assert result.estimates_blinded is True

    halted = next(s for s in result.stages if s.result == "halted")
    assert "active-comparator" in halted.remediation.lower()
    assert halted.reasons  # carries the separation reasons for the manuscript

    walked = [s.stage for s in result.stages]
    assert walked == ["design", "phenotype", "cohort_diagnostics", "data_quality", "study_diagnostics"]
    assert "publication" not in walked  # never reached


async def test_full_pass_advances_to_publication():
    gates = [_gate(s, "passed") for s in (
        "design", "phenotype", "cohort_diagnostics", "data_quality",
        "study_diagnostics", "estimation_calibration", "publication",
    )]
    orch = StudyOrchestrator(OrchestratorTools(FakeApi(gates), "tok", "clean-study"))

    result = await orch.run()

    assert result.halted_at is None
    assert result.advanced_to == "publication"
    assert result.estimates_blinded is False


async def test_s6_calibration_halt_keeps_estimates_blinded():
    gates = [_gate(s, "passed") for s in ("design", "phenotype", "cohort_diagnostics", "data_quality", "study_diagnostics")]
    gates.append(_gate("estimation_calibration", "failed", ["insufficient_controls (2 informative)"]))
    gates.append(_gate("publication", "pending"))
    orch = StudyOrchestrator(OrchestratorTools(FakeApi(gates), "tok", "few-controls"))

    result = await orch.run()

    assert result.halted_at == "estimation_calibration"
    # S5 cleared, so estimates are unblinded but publication is still blocked on calibration.
    assert result.estimates_blinded is False
    halted = next(s for s in result.stages if s.result == "halted")
    assert "negative controls" in halted.remediation.lower()


async def test_gating_disabled_clears_everything():
    """With STUDIES_GATING_ENABLED=false the server lets everything proceed; the
    FSM must mirror that and never halt."""
    gates = [_gate("study_diagnostics", "failed", ["separation"])]
    orch = StudyOrchestrator(OrchestratorTools(FakeApi(gates, gating_enabled=False), "tok", "ungated"))

    result = await orch.run()

    assert result.halted_at is None
    assert result.gating_enabled is False


def test_guard_blocks_estimation_until_prerequisites_clear():
    guard = GateGuard(gating_enabled=True)
    gates = [_gate("cohort_diagnostics", "failed", ["0 subjects"]), _gate("data_quality", "passed")]

    with pytest.raises(GateBlocked) as exc:
        guard.assert_may_run("run_estimation", gates)
    assert exc.value.prerequisite == "cohort_diagnostics"
    assert "0 subjects" in exc.value.reasons


def test_guard_blocks_export_until_calibration_clears():
    guard = GateGuard(gating_enabled=True)
    gates = [_gate("study_diagnostics", "passed"), _gate("estimation_calibration", "failed", ["insufficient_controls"])]

    with pytest.raises(GateBlocked) as exc:
        guard.assert_may_run("export_publication", gates)
    assert exc.value.prerequisite == "estimation_calibration"


async def test_execute_path_runs_evaluate_and_is_guarded():
    """The live staged path evaluates gates; estimation stays guarded behind
    S3+S4. Here S3/S4 are cleared so execution proceeds to evaluate_gates."""
    api = FakeApi(STUDY_114_GATES)
    orch = StudyOrchestrator(OrchestratorTools(api, "tok", "hypertension-v3"))

    result = await orch.run(source_id=47, execute=True)

    assert ("POST", "studies/hypertension-v3/gates/evaluate") in api.calls
    assert result.halted_at == "study_diagnostics"  # still halts after evaluation


# ---------------------------------------------------------------------------
# Fail-closed behaviour (M0.8 Phase 0). An unreadable ledger or a failed action
# must stop the run. It must never be read as "gating disabled", and rows that
# were green before the failure must never be used to report advancement.
# ---------------------------------------------------------------------------

ALL_PASSED = [_gate(s, "passed") for s in (
    "design", "phenotype", "cohort_diagnostics", "data_quality",
    "study_diagnostics", "estimation_calibration", "publication",
)]

FAILED_CALL = {"success": False, "status": 503, "error": "Service Unavailable"}


class ScriptedApi:
    """Returns a queued reply per endpoint kind, in call order, and records calls.

    ``gates`` replies are consumed one per ``GET .../gates``; the last one repeats.
    """

    def __init__(
        self,
        gates: list[Any],
        evaluate: Any = None,
        execute: Any = None,
    ) -> None:
        self._gates = list(gates)
        self._evaluate = evaluate if evaluate is not None else {"success": True, "status": 200, "data": {}}
        self._execute = execute if execute is not None else {"success": True, "status": 202, "data": {}}
        self.calls: list[tuple[str, str]] = []

    async def call(
        self,
        method: str,
        path: str,
        auth_token: str,
        data: Optional[dict[str, Any]] = None,
        timeout: float = 60.0,
    ) -> Any:
        self.calls.append((method, path))
        if path.endswith("/gates"):
            return self._gates.pop(0) if len(self._gates) > 1 else self._gates[0]
        if path.endswith("/gates/evaluate"):
            return self._evaluate
        return self._execute


def _ledger(gates: Any, gating_enabled: Any = True) -> dict[str, Any]:
    return {"success": True, "status": 200, "data": {"data": gates, "gating_enabled": gating_enabled}}


def _orch(api: Any) -> StudyOrchestrator:
    return StudyOrchestrator(OrchestratorTools(api, "tok", "synthetic-study"))


@pytest.mark.parametrize(
    "reply",
    [
        FAILED_CALL,
        {"success": False, "status": 0, "error": "Request timed out after 60.0s"},
        None,
        "not an envelope",
        {"success": True, "status": 200},
        {"success": True, "status": 200, "data": "<html>gateway error</html>"},
        {"success": True, "status": 200, "data": []},
        {"success": "true", "status": 200, "data": {"data": ALL_PASSED, "gating_enabled": True}},
        {"success": True, "status": 500, "data": {"data": ALL_PASSED, "gating_enabled": True}},
        {"success": True, "status": 200, "data": {"data": ALL_PASSED}},
        _ledger(ALL_PASSED, gating_enabled="false"),
        _ledger(ALL_PASSED, gating_enabled=None),
        _ledger(ALL_PASSED, gating_enabled=0),
        _ledger(None),
        _ledger({"design": "passed"}),
        _ledger(["passed"]),
        _ledger([{"stage": "design"}]),
        _ledger([{"status": "passed"}]),
        _ledger([{"stage": "design", "status": None}]),
        _ledger(ALL_PASSED + [_gate("study_diagnostics", "failed", ["separation"])]),
    ],
)
async def test_unreadable_initial_ledger_stops_the_run(reply: Any):
    """Every one of these used to be read as "no gates, gating disabled", which
    reported the study as advanced to publication with estimates unblinded."""
    api = ScriptedApi([reply])

    with pytest.raises(LedgerUnavailable):
        await _orch(api).run()

    assert api.calls == [("GET", "studies/synthetic-study/gates")]


async def test_failed_evaluation_does_not_fall_back_to_older_green_gates():
    """Evaluation fails while the rows on record are all green from an earlier
    run. The run must stop at the failed call and not re-read the ledger."""
    api = ScriptedApi([_ledger(ALL_PASSED)], evaluate=FAILED_CALL)

    with pytest.raises(LedgerUnavailable) as exc:
        await _orch(api).run(source_id=47, execute=True)

    assert exc.value.step == "evaluate gates"
    assert api.calls == [
        ("GET", "studies/synthetic-study/gates"),
        ("POST", "studies/synthetic-study/gates/evaluate"),
    ]


async def test_unreadable_ledger_after_evaluation_stops_the_run():
    api = ScriptedApi([_ledger(ALL_PASSED), FAILED_CALL])

    with pytest.raises(LedgerUnavailable) as exc:
        await _orch(api).run(source_id=47, execute=True)

    assert exc.value.step == "re-read gates after evaluate"


async def test_failed_study_execution_stops_before_any_reread():
    blocked = [_gate("cohort_diagnostics", "pending"), _gate("data_quality", "pending")]
    api = ScriptedApi([_ledger(blocked), _ledger(ALL_PASSED)], execute=FAILED_CALL)

    with pytest.raises(LedgerUnavailable) as exc:
        await _orch(api).run(source_id=47, execute=True)

    assert exc.value.step == "execute study"
    assert api.calls == [
        ("GET", "studies/synthetic-study/gates"),
        ("POST", "studies/synthetic-study/execute"),
    ]


async def test_unreadable_ledger_after_execution_stops_the_run():
    blocked = [_gate("cohort_diagnostics", "pending"), _gate("data_quality", "pending")]
    api = ScriptedApi([_ledger(blocked), {"success": True, "status": 200, "data": {}}])

    with pytest.raises(LedgerUnavailable) as exc:
        await _orch(api).run(source_id=47, execute=True)

    assert exc.value.step == "re-read gates after execute"
    assert ("POST", "studies/synthetic-study/gates/evaluate") not in api.calls


async def test_execution_without_a_source_is_refused_rather_than_sent_as_zero():
    blocked = [_gate("cohort_diagnostics", "pending"), _gate("data_quality", "pending")]
    api = ScriptedApi([_ledger(blocked)])

    with pytest.raises(LedgerUnavailable):
        await _orch(api).run(execute=True)

    assert api.calls == [("GET", "studies/synthetic-study/gates")]


async def test_prerequisites_still_blocked_after_execution_raise_gate_blocked():
    """A successful execute that leaves S3 failed is a scientific halt, reported
    as blocked, and gates are not evaluated."""
    before = [_gate("cohort_diagnostics", "pending"), _gate("data_quality", "passed")]
    after = [_gate("cohort_diagnostics", "failed", ["0 subjects"]), _gate("data_quality", "passed")]
    api = ScriptedApi([_ledger(before), _ledger(after)])

    with pytest.raises(GateBlocked) as exc:
        await _orch(api).run(source_id=47, execute=True)

    assert exc.value.prerequisite == "cohort_diagnostics"
    assert ("POST", "studies/synthetic-study/gates/evaluate") not in api.calls


async def test_explicitly_disabled_gating_is_still_honoured():
    """Control: a successful reply with gating_enabled exactly False is the one
    case that reads as disabled."""
    api = ScriptedApi([_ledger([_gate("study_diagnostics", "failed", ["separation"])], gating_enabled=False)])

    result = await _orch(api).run()

    assert result.halted_at is None
    assert result.gating_enabled is False


async def test_empty_ledger_with_gating_on_halts_at_the_first_stage():
    """Control: a valid but empty ledger is readable; nothing has cleared."""
    result = await _orch(ScriptedApi([_ledger([])])).run()

    assert result.halted_at == "design"
    assert result.advanced_to is None
    assert result.estimates_blinded is True


async def test_valid_execute_path_still_advances():
    """Control: the checks do not break a clean run."""
    api = ScriptedApi([_ledger(ALL_PASSED)])

    result = await _orch(api).run(source_id=47, execute=True)

    assert result.advanced_to == "publication"
    assert result.actions_taken == ["evaluate_gates"]


def test_guard_refuses_an_action_it_has_no_rule_for():
    with pytest.raises(UnknownAction):
        GateGuard(gating_enabled=True).assert_may_run("drop_everything", ALL_PASSED)


def test_guard_refuses_unknown_action_even_with_gating_disabled():
    with pytest.raises(UnknownAction):
        GateGuard(gating_enabled=False).assert_may_run("drop_everything", [])


def test_guard_allows_known_action_with_gating_disabled():
    GateGuard(gating_enabled=False).assert_may_run("run_estimation", [])


async def test_router_reports_a_blinded_non_advancing_error(monkeypatch: pytest.MonkeyPatch):
    """The HTTP surface Laravel relays: an unreadable ledger comes back as an
    error with nothing advanced and estimates blinded, not as a 500 and not ok."""
    api = ScriptedApi([FAILED_CALL])
    monkeypatch.setattr("app.routers.orchestrator.AgencyApiClient", lambda: api)

    body = await run_orchestration(
        OrchestrateRequest(study_ref="synthetic-study", scoped_token="tok", execute=False)
    )

    assert body["status"] == "error"
    assert body["advanced_to"] is None
    assert body["estimates_blinded"] is True
    assert body["gating_enabled"] is None
    assert "read gates" in body["message"]
    assert "tok" not in body["message"]

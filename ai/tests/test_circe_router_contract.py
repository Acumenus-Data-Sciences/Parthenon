"""Contract tests for the Circe router against the real ohdsi-circepy library.

No mocks: the point is to catch circepy API drift (module moves, constructor
changes, missing templates), which previously broke /compile and /render.
"""

import copy
from typing import Any

from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)

# "All-Cause Death" fixture expression, as stored by the backend. Note the PHP
# json_encode() shape: empty objects arrive as [] (e.g. "Death": []).
ALL_CAUSE_DEATH: dict[str, Any] = {
    "ConceptSets": [],
    "QualifiedLimit": {"Type": "First"},
    "ExpressionLimit": {"Type": "First"},
    "PrimaryCriteria": {
        "CriteriaList": [{"Death": []}],
        "ObservationWindow": {"PostDays": 0, "PriorDays": 0},
    },
    "CollapseSettings": {"EraPad": 0, "CollapseType": "ERA"},
    "CensoringCriteria": [],
}


def _expression(**overrides: Any) -> dict[str, Any]:
    expression = copy.deepcopy(ALL_CAUSE_DEATH)
    expression.update(overrides)
    return expression


def test_compile_returns_sql() -> None:
    response = client.post("/circe/compile", json={"expression": _expression(), "cohort_id": 42})
    assert response.status_code == 200, response.text
    body = response.json()
    assert set(body) == {"sql", "cohort_id", "generate_stats"}
    assert body["cohort_id"] == 42
    assert "#qualified_events" in body["sql"]
    assert "@cdm_database_schema" not in body["sql"]  # schema placeholders are resolved


def test_compile_accepts_php_empty_censor_window() -> None:
    response = client.post("/circe/compile", json={"expression": _expression(CensorWindow=[])})
    assert response.status_code == 200, response.text


def test_compile_without_primary_criteria_is_422_with_clear_message() -> None:
    expression = _expression()
    del expression["PrimaryCriteria"]
    response = client.post("/circe/compile", json={"expression": expression})
    assert response.status_code == 422
    assert "PrimaryCriteria" in response.json()["detail"]


def test_validate_returns_readable_warnings() -> None:
    response = client.post("/circe/validate", json={"expression": _expression(CensorWindow=[])})
    assert response.status_code == 200, response.text
    body = response.json()
    assert isinstance(body["valid"], bool)
    for warning in body["warnings"]:
        assert set(warning) == {"message", "severity"}
        assert "object at 0x" not in warning["message"]


def test_render_returns_markdown() -> None:
    response = client.post("/circe/render", json={"expression": _expression()})
    assert response.status_code == 200, response.text
    assert "Cohort Entry Events" in response.json()["markdown"]

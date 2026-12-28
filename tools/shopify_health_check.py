"""Read-only Shopify app health check.

The input export contains Client Secrets. Keep it local and delete it after
the check. This script never prints credentials and never changes Shopify data.
"""

from __future__ import annotations

import json
import base64
import hashlib
import hmac
import sys
import time
import uuid
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode, urlparse
from urllib.request import Request, urlopen


# These values can be edited in PyCharm.
EXPORT_FILE = Path("shopify-stores-health.json")
RESULT_FILE = Path("shopify-health-results.json")
REQUEST_TIMEOUT_SECONDS = 20
CHECK_WEBHOOK_ENDPOINT = True

SHOP_QUERY = "query { shop { id name myshopifyDomain } }"
ORDERS_QUERY = """
query OrdersHealth($query: String!) {
  orders(first: 1, query: $query, sortKey: UPDATED_AT) {
    nodes { id name }
    pageInfo { hasNextPage }
  }
}
"""
WEBHOOKS_QUERY = """
query WebhooksHealth {
  webhookSubscriptions(first: 1) { nodes { id topic uri } }
}
"""


def normalise_shop_domain(store: dict) -> str:
    for value in (store.get("shop_login_url"), store.get("domain")):
        raw = str(value or "").strip()
        if not raw:
            continue
        parsed = urlparse(raw if "://" in raw else f"https://{raw}")
        host = (parsed.hostname or "").lower().strip(".")
        if host.endswith(".myshopify.com"):
            return host
    return ""


def parse_json(raw: str) -> dict:
    try:
        value = json.loads(raw) if raw else {}
    except json.JSONDecodeError:
        return {"raw": raw[:500]}
    return value if isinstance(value, dict) else {"value": value}


def post_json(url: str, body: dict, headers: dict) -> tuple[int, dict]:
    request = Request(
        url,
        data=json.dumps(body).encode("utf-8"),
        headers={"Accept": "application/json", "Content-Type": "application/json", **headers},
        method="POST",
    )
    try:
        with urlopen(request, timeout=REQUEST_TIMEOUT_SECONDS) as response:
            return response.status, parse_json(response.read().decode("utf-8", errors="replace"))
    except HTTPError as error:
        return error.code, parse_json(error.read().decode("utf-8", errors="replace"))
    except (URLError, TimeoutError, OSError) as error:
        raise RuntimeError(str(error)) from error


def get_token(domain: str, client_id: str, client_secret: str) -> tuple[int, dict]:
    request = Request(
        f"https://{domain}/admin/oauth/access_token",
        data=urlencode({
            "grant_type": "client_credentials",
            "client_id": client_id,
            "client_secret": client_secret,
        }).encode("utf-8"),
        headers={"Accept": "application/json", "Content-Type": "application/x-www-form-urlencoded"},
        method="POST",
    )
    try:
        with urlopen(request, timeout=REQUEST_TIMEOUT_SECONDS) as response:
            return response.status, parse_json(response.read().decode("utf-8", errors="replace"))
    except HTTPError as error:
        return error.code, parse_json(error.read().decode("utf-8", errors="replace"))
    except (URLError, TimeoutError, OSError) as error:
        raise RuntimeError(str(error)) from error


def graphql(domain: str, version: str, token: str, query: str, variables: dict | None = None) -> tuple[int, dict]:
    return post_json(
        f"https://{domain}/admin/api/{version}/graphql.json",
        {"query": query, "variables": variables or {}},
        {"X-Shopify-Access-Token": token},
    )


def graphql_errors(payload: dict) -> list[str]:
    errors = payload.get("errors", [])
    if not isinstance(errors, list):
        return [str(errors)]
    return [str(item.get("message", item)) if isinstance(item, dict) else str(item) for item in errors]


def check_webhook_endpoint(url: str, domain: str, client_secret: str) -> dict:
    if not url:
        return {"status": "not_configured", "message": "没有配置 Webhook URL"}
    parsed = urlparse(url)
    if parsed.scheme != "https" or not parsed.netloc:
        return {"status": "invalid", "message": "Webhook URL 必须是 HTTPS 地址"}
    body = b"{}"
    signature = base64.b64encode(hmac.new(client_secret.encode("utf-8"), body, hashlib.sha256).digest()).decode("ascii")
    request = Request(
        url,
        data=body,
        headers={
            "Accept": "application/json",
            "Content-Type": "application/json",
            "X-Shopify-Shop-Domain": domain,
            "X-Shopify-Webhook-Id": str(uuid.uuid4()),
            "X-Shopify-Hmac-Sha256": signature,
            "X-Shopify-Topic": "order_transactions/create",
        },
        method="POST",
    )
    try:
        with urlopen(request, timeout=REQUEST_TIMEOUT_SECONDS) as response:
            return {"status": "reachable", "http_status": response.status}
    except HTTPError as error:
        return {"status": "failed", "http_status": error.code, "message": "Webhook POST 被应用拒绝"}
    except (URLError, TimeoutError, OSError) as error:
        return {"status": "unreachable", "message": str(error)}


def check_store(store: dict) -> dict:
    domain = normalise_shop_domain(store)
    result = {
        "store_id": store.get("store_id"),
        "store_name": store.get("store_name"),
        "domain": domain,
        "shop_status": store.get("shop_status"),
        "token": {},
        "shop_api": {},
        "orders_api": {},
        "webhooks_api": {},
        "webhook_endpoint": {},
    }
    if not domain:
        result.update(overall="failed", message="没有有效的 *.myshopify.com 域名")
        return result
    if not store.get("client_id") or not store.get("client_secret"):
        result.update(overall="failed", message="Client ID 或 Client Secret 为空")
        return result

    try:
        token_status, token_payload = get_token(domain, str(store["client_id"]), str(store["client_secret"]))
    except RuntimeError as error:
        result.update(overall="failed", message=f"Token 请求失败：{error}")
        return result
    token = str(token_payload.get("access_token") or "")
    result["token"] = {
        "ok": bool(token) and 200 <= token_status < 300,
        "http_status": token_status,
        "scopes": token_payload.get("scope"),
        "error": token_payload.get("error_description") or token_payload.get("error"),
    }
    if not token:
        result.update(overall="failed", message="没有获取到 Access Token")
        return result

    version = str(store.get("api_version") or "2026-01")
    for key, query, variables in [
        ("shop_api", SHOP_QUERY, None),
        ("orders_api", ORDERS_QUERY, {"query": "created_at:>=2000-01-01"}),
        ("webhooks_api", WEBHOOKS_QUERY, None),
    ]:
        try:
            http_status, payload = graphql(domain, version, token, query, variables)
            errors = graphql_errors(payload)
            result[key] = {"ok": 200 <= http_status < 300 and not errors, "http_status": http_status, "graphql_errors": errors}
        except RuntimeError as error:
            result[key] = {"ok": False, "message": str(error)}
    if CHECK_WEBHOOK_ENDPOINT:
        result["webhook_endpoint"] = check_webhook_endpoint(
            str(store.get("webhook_url") or ""), domain, str(store.get("client_secret") or "")
        )
    required = ["token", "shop_api", "orders_api", "webhooks_api"]
    result["overall"] = "ok" if all(result[key].get("ok") for key in required) else "failed"
    return result


def main() -> int:
    source = Path(sys.argv[1]) if len(sys.argv) > 1 else EXPORT_FILE
    if not source.exists():
        print(f"找不到导出文件：{source}")
        return 2
    data = json.loads(source.read_text(encoding="utf-8"))
    stores = data.get("stores", [])
    if not isinstance(stores, list):
        print("导出文件中的 stores 不是数组")
        return 2
    results = []
    for index, store in enumerate(stores, start=1):
        print(f"[{index}/{len(stores)}] 检查 {store.get('store_name') or store.get('store_id')} ...", flush=True)
        result = check_store(store)
        results.append(result)
        print(f"  {result.get('overall', 'failed')} {result.get('message', '')}", flush=True)
    output = {
        "checked_at": time.strftime("%Y-%m-%dT%H:%M:%SZ", time.gmtime()),
        "count": len(results),
        "ok": sum(item.get("overall") == "ok" for item in results),
        "failed": sum(item.get("overall") != "ok" for item in results),
        "results": results,
    }
    RESULT_FILE.write_text(json.dumps(output, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"检查完成，结果已写入：{RESULT_FILE}")
    return 0 if output["failed"] == 0 else 1


if __name__ == "__main__":
    raise SystemExit(main())

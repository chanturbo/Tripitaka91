"""
Shared credential lookup for the local maintenance scripts under tools/.

Never hardcode DB credentials in a committed script. Values come from (first
match wins):
  1. Environment variables (TRI91_DB_HOST, TRI91_DB_PORT, TRI91_DB_USER,
     TRI91_DB_PASS, TRI91_DB_NAME)
  2. <repo root>/tri91_config/secrets.php (gitignored; the same file the
     website's public_site/workspace/secrets_loader.php reads on the server)

Usage:
    sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))
    from tri91_secrets import production_db_config
    conn = pymysql.connect(**production_db_config(), charset="utf8mb4")
"""

import os
import re

REPO_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
SECRETS_PHP = os.path.join(REPO_ROOT, "tri91_config", "secrets.php")

_cache = None


def _load_php_secrets():
    global _cache
    if _cache is None:
        _cache = {}
        if os.path.isfile(SECRETS_PHP):
            with open(SECRETS_PHP, encoding="utf-8") as fh:
                _cache = dict(re.findall(r"'(\w+)'\s*=>\s*'([^']*)'", fh.read()))
    return _cache


def secret(key, env=None):
    if env and os.environ.get(env):
        return os.environ[env]
    value = _load_php_secrets().get(key)
    if value is None:
        raise SystemExit(
            "Missing setting %r: set env %s or add it to %s" % (key, env or "-", SECRETS_PHP)
        )
    return value


def production_db_config():
    """Direct (remote) connection settings for the production DB."""
    return dict(
        host=secret("db_remote_host", "TRI91_DB_HOST"),
        port=int(secret("db_remote_port", "TRI91_DB_PORT")),
        user=secret("db_user", "TRI91_DB_USER"),
        password=secret("db_pass", "TRI91_DB_PASS"),
        database=secret("db_name", "TRI91_DB_NAME"),
    )


def anthropic_api_key():
    """Used by tools/log_edit_bulk_review/llm_review.py. Checks the
    ANTHROPIC_API_KEY env var first (same precedence the Anthropic SDK's
    own zero-arg client would use), then falls back to an 'anthropic_api_key'
    entry in tri91_config/secrets.php -- add one there if you don't want to
    set the env var every session."""
    return secret("anthropic_api_key", "ANTHROPIC_API_KEY")

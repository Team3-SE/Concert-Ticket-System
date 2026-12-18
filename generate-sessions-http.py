#!/usr/bin/env python3
"""
generate-sessions-http.py
ล็อกอินบัญชี USER ผ่าน HTTP แล้วบันทึกเป็นไฟล์ JSON สำหรับ K6_SESSIONS_FILE

หมายเหตุ:
- route POST /auth/login มี throttle:10,1,login (10 ครั้ง/นาที/IP)
- รองรับทั้งไฟล์ JSON ([{email, password}]) และตาราง Markdown (เช่น performance_test_users.md)
- เมื่อติด throttle จะอ่านเวลารอจากเซิร์ฟเวอร์แล้วหน่วงเวลาและลองใหม่ให้อัตโนมัติ พร้อมบันทึกผลระหว่างทาง
- หากต้องการสร้าง 400 / 1,000 sessions ในครั้งเดียวโดยไม่รอ throttle แนะนำ generate-sessions-server.php บนฝั่งเซิร์ฟเวอร์
"""

import argparse
import http.cookiejar
import json
import os
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request


class ThrottleError(RuntimeError):
    def __init__(self, wait_seconds: int, message: str):
        super().__init__(message)
        self.wait_seconds = wait_seconds


def parse_markdown_accounts(md_path: str, default_password: str) -> list[dict]:
    with open(md_path, "r", encoding="utf-8") as f:
        lines = f.read().splitlines()

    headers: list[str] | None = None
    in_table = False
    saw_separator = False
    accounts: list[dict] = []

    for raw_line in lines:
        line = raw_line.strip()
        if not (line.startswith("|") and line.endswith("|")):
            if headers is not None and accounts:
                break
            headers = None
            in_table = False
            saw_separator = False
            continue

        cells = [cell.strip() for cell in line[1:-1].split("|")]
        is_separator = bool(cells) and all(re.fullmatch(r":?-{3,}:?", cell) for cell in cells if cell)

        if not in_table:
            in_table = True
            saw_separator = False
            normalized = [cell.strip("`").strip().lower() for cell in cells]
            if "email" in normalized and "password" in normalized:
                headers = normalized
            else:
                headers = None
            continue

        if is_separator:
            saw_separator = True
            continue

        if headers is None or not saw_separator:
            continue

        row = dict(zip(headers, cells))
        email = row.get("email", "").strip()
        if not email or "@" not in email:
            continue
        password = row.get("password", "").strip() or default_password
        accounts.append({"email": email, "password": password})

    return accounts


def extract_throttle_wait(text: str, retry_after_header: str | None = None) -> int | None:
    if retry_after_header and retry_after_header.strip().isdigit():
        return max(1, int(retry_after_header.strip()))

    for pattern in (
        r"กรุณารอ\s*(\d+)\s*วินาที",
        r"try again in\s*(\d+)\s*seconds",
        r"(\d+)\s*seconds?",
    ):
        m = re.search(pattern, text, re.IGNORECASE)
        if m and ("ถี่เกินไป" in text or "Too Many" in text or "try again" in text.lower() or "throttle" in text.lower()):
            return max(1, int(m.group(1)))

    if "ส่งคำขอถี่เกินไป" in text or "Too Many Requests" in text or "Too Many Attempts" in text:
        return 60
    return None


def login_one(base_url: str, email: str, password: str, session_cookie_name: str) -> dict:
    cj = http.cookiejar.CookieJar()
    opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))

    html1 = opener.open(f"{base_url}/", timeout=10).read().decode("utf-8", "ignore")
    m1 = re.search(r'<meta name="csrf-token" content="([^"]+)"', html1)
    if not m1:
        raise RuntimeError(f"CSRF token not found on {base_url}/")

    body = urllib.parse.urlencode({
        "_token": m1.group(1),
        "email": email,
        "password": password,
    }).encode("utf-8")
    req = urllib.request.Request(f"{base_url}/auth/login", data=body, method="POST")
    try:
        resp = opener.open(req, timeout=10)
        html2 = resp.read().decode("utf-8", "ignore")
    except urllib.error.HTTPError as exc:
        err_body = exc.read().decode("utf-8", "ignore")
        if exc.code == 429:
            wait_sec = extract_throttle_wait(err_body, exc.headers.get("Retry-After")) or 60
            raise ThrottleError(wait_sec, f"HTTP 429 throttled for {email}, wait {wait_sec}s") from exc
        raise

    if "/auth/logout" not in html2:
        wait_sec = extract_throttle_wait(html2)
        if wait_sec is not None:
            raise ThrottleError(wait_sec, f"Throttled for {email}, wait {wait_sec}s")
        raise RuntimeError(f"Login failed for {email} (redirected to {resp.geturl()})")

    m2 = re.search(r'<meta name="csrf-token" content="([^"]+)"', html2)
    if not m2:
        raise RuntimeError(f"Post-login CSRF token not found for {email}")

    cookies = {c.name: c.value for c in cj}
    if session_cookie_name not in cookies:
        raise RuntimeError(f"Missing session cookie '{session_cookie_name}' for {email}")

    return {
        "cookieHeader": f"{session_cookie_name}={cookies[session_cookie_name]}",
        "csrfToken": m2.group(1),
    }


def write_sessions_atomic(out_path: str, sessions: list[dict]) -> None:
    tmp_path = f"{out_path}.tmp"
    with open(tmp_path, "w", encoding="utf-8") as f:
        json.dump(sessions, f, indent=2)
    os.replace(tmp_path, out_path)


def main():
    parser = argparse.ArgumentParser(description="Generate k6 K6_SESSIONS JSON via HTTP login.")
    parser.add_argument("--base-url", default="http://dekdee2.informatics.buu.ac.th:9171")
    parser.add_argument("--accounts-file", help="JSON file ([{email, password}]) or Markdown user table (.md)")
    parser.add_argument("--markdown-file", help="Markdown user table file (e.g. performance_test_users.md)")
    parser.add_argument("--emails", nargs="*", help="Space-separated emails using --password")
    parser.add_argument("--password", default="Password123!")
    parser.add_argument("--cookie-name", default="concert-ticket-system-session")
    parser.add_argument("--delay", type=float, default=0.0, help="Seconds to sleep between logins")
    parser.add_argument("--limit", type=int, default=0, help="Max number of accounts to process (0 = all)")
    parser.add_argument("--max-retries", type=int, default=5, help="Max retries per account when throttled")
    parser.add_argument("--out", default="k6-sessions.json")
    args = parser.parse_args()

    base_url = args.base_url.rstrip("/")
    accounts = []
    if args.markdown_file:
        accounts = parse_markdown_accounts(args.markdown_file, args.password)
    elif args.accounts_file:
        if args.accounts_file.lower().endswith(".md"):
            accounts = parse_markdown_accounts(args.accounts_file, args.password)
        else:
            with open(args.accounts_file, "r", encoding="utf-8") as f:
                accounts = json.load(f)
    elif args.emails:
        accounts = [{"email": e, "password": args.password} for e in args.emails]
    else:
        accounts = [
            {"email": "user1@example.com", "password": args.password},
            {"email": "user2@example.com", "password": args.password},
            {"email": "user3@example.com", "password": args.password},
            {"email": "user4@example.com", "password": args.password},
            {"email": "crowd@example.com", "password": args.password},
        ]

    if args.limit > 0:
        accounts = accounts[:args.limit]

    sessions = []
    for idx, acc in enumerate(accounts):
        email = acc["email"]
        password = acc.get("password", args.password)
        attempt = 0
        while True:
            try:
                sess = login_one(base_url, email, password, args.cookie_name)
                sessions.append(sess)
                write_sessions_atomic(args.out, sessions)
                print(f"[OK] {idx + 1}/{len(accounts)} {email} (total={len(sessions)})", file=sys.stderr, flush=True)
                break
            except ThrottleError as exc:
                attempt += 1
                if attempt > args.max_retries:
                    print(f"[SKIP] {email}: exceeded max throttle retries ({exc})", file=sys.stderr, flush=True)
                    break
                sleep_sec = exc.wait_seconds + 1
                print(
                    f"[THROTTLE] {idx + 1}/{len(accounts)} {email}: waiting {sleep_sec}s (retry {attempt}/{args.max_retries})",
                    file=sys.stderr,
                    flush=True,
                )
                time.sleep(sleep_sec)
            except Exception as exc:
                print(f"[SKIP] {email}: {exc}", file=sys.stderr, flush=True)
                break

        if args.delay > 0 and idx + 1 < len(accounts):
            time.sleep(args.delay)

    write_sessions_atomic(args.out, sessions)
    print(f"Wrote {len(sessions)} sessions to {args.out}", file=sys.stderr, flush=True)


if __name__ == "__main__":
    main()

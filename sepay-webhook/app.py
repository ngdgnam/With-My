"""SePay webhook - Python (Flask + PyMySQL)
Chạy: pip install -r requirements.txt && python app.py
Production: gunicorn -w 2 -b 0.0.0.0:3000 app:app
"""
import hmac
import json
import os
import re
from datetime import datetime

import pymysql
from flask import Flask, jsonify, request

app = Flask(__name__)

DB = dict(
    host=os.getenv("DB_HOST", "127.0.0.1"),
    user=os.getenv("DB_USER", "root"),
    password=os.getenv("DB_PASS", ""),
    database=os.getenv("DB_NAME", "sepay_webhook"),
    charset="utf8mb4",
    autocommit=True,
)
API_KEY = os.getenv("SEPAY_API_KEY", "")


@app.post("/webhook")
def webhook():
    # Xác thực: Authorization: Apikey <KEY>
    if API_KEY:
        auth = request.headers.get("Authorization", "")
        provided = re.sub(r"^Apikey\s+", "", auth, flags=re.I).strip()
        if not hmac.compare_digest(API_KEY, provided):
            return jsonify(success=False, message="Unauthorized"), 401

    d = request.get_json(silent=True)
    if not isinstance(d, dict) or "id" not in d:
        return jsonify(success=False, message="Invalid payload"), 400

    amount = int(d.get("transferAmount") or 0)
    amount_in = amount if d.get("transferType") == "in" else 0
    amount_out = amount if d.get("transferType") == "out" else 0

    conn = pymysql.connect(**DB)
    try:
        with conn.cursor() as cur:
            cur.execute(
                """INSERT INTO transactions
                   (sepay_id, gateway, transaction_date, account_number, sub_account, code,
                    amount_in, amount_out, accumulated, content, reference_code, body)
                   VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)""",
                (
                    d["id"],
                    d.get("gateway", ""),
                    d.get("transactionDate") or datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
                    d.get("accountNumber"),
                    d.get("subAccount"),
                    d.get("code"),
                    amount_in,
                    amount_out,
                    int(d.get("accumulated") or 0),
                    d.get("content"),
                    d.get("referenceCode"),
                    json.dumps(d, ensure_ascii=False),
                ),
            )
        # TODO: xử lý nghiệp vụ (đối chiếu đơn hàng theo d["code"] / d["content"] ...)
        return jsonify(success=True), 200
    except pymysql.err.IntegrityError as e:
        if e.args[0] == 1062:  # trùng sepay_id
            return jsonify(success=True, message="Duplicate, ignored"), 200
        raise
    except Exception as e:  # noqa: BLE001
        app.logger.exception("SePay webhook error: %s", e)
        return jsonify(success=False, message="Server error"), 500
    finally:
        conn.close()


if __name__ == "__main__":
    app.run(host="0.0.0.0", port=int(os.getenv("PORT", 3000)))

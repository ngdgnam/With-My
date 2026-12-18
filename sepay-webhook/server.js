// SePay webhook - Node.js (Express + mysql2)
// Chạy: npm install && node server.js
require('dotenv').config();
const express = require('express');
const mysql = require('mysql2/promise');
const crypto = require('crypto');

const app = express();
app.use(express.json({ limit: '1mb' }));

const pool = mysql.createPool({
  host: process.env.DB_HOST || '127.0.0.1',
  user: process.env.DB_USER || 'root',
  password: process.env.DB_PASS || '',
  database: process.env.DB_NAME || 'sepay_webhook',
  charset: 'utf8mb4',
  waitForConnections: true,
  connectionLimit: 10,
});

const API_KEY = process.env.SEPAY_API_KEY || '';

function safeEqual(a, b) {
  const ba = Buffer.from(a);
  const bb = Buffer.from(b);
  return ba.length === bb.length && crypto.timingSafeEqual(ba, bb);
}

app.post('/webhook', async (req, res) => {
  // Xác thực: Authorization: Apikey <KEY>
  if (API_KEY) {
    const auth = req.get('Authorization') || '';
    const provided = auth.replace(/^Apikey\s+/i, '').trim();
    if (!safeEqual(API_KEY, provided)) {
      return res.status(401).json({ success: false, message: 'Unauthorized' });
    }
  }

  const d = req.body;
  if (!d || d.id === undefined) {
    return res.status(400).json({ success: false, message: 'Invalid payload' });
  }

  const amount = Number(d.transferAmount || 0);
  const amountIn = d.transferType === 'in' ? amount : 0;
  const amountOut = d.transferType === 'out' ? amount : 0;

  try {
    await pool.execute(
      `INSERT INTO transactions
       (sepay_id, gateway, transaction_date, account_number, sub_account, code,
        amount_in, amount_out, accumulated, content, reference_code, body)
       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
      [
        d.id,
        d.gateway || '',
        d.transactionDate || new Date().toISOString().slice(0, 19).replace('T', ' '),
        d.accountNumber ?? null,
        d.subAccount ?? null,
        d.code ?? null,
        amountIn,
        amountOut,
        Number(d.accumulated || 0),
        d.content ?? null,
        d.referenceCode ?? null,
        JSON.stringify(d),
      ]
    );

    // TODO: xử lý nghiệp vụ (đối chiếu đơn hàng theo d.code / d.content ...)

    res.status(200).json({ success: true });
  } catch (err) {
    if (err.code === 'ER_DUP_ENTRY') {
      return res.status(200).json({ success: true, message: 'Duplicate, ignored' });
    }
    console.error('SePay webhook error:', err);
    res.status(500).json({ success: false, message: 'Server error' });
  }
});

const port = process.env.PORT || 3000;
app.listen(port, () => console.log(`Webhook listening on :${port}/webhook`));

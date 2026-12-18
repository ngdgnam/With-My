# SePay Webhook

Nhận thông báo giao dịch từ SePay và lưu vào MySQL. Có 3 bản: PHP, Node.js, Python. Chọn một.

## 1. Tạo database
```
mysql -u root -p < schema.sql
```

## 2. Chọn một bản chạy

**PHP** (hosting/cPanel): upload `webhook.php`, sửa thông tin DB và `API_KEY` ở đầu file
(hoặc đặt biến môi trường). URL webhook: `https://domain.com/webhook.php`

**Node.js**
```
cp env.example .env   # rồi sửa giá trị
npm install
node server.js
```
URL webhook: `https://domain.com/webhook`

**Python**
```
cp env.example .env
pip install -r requirements.txt
gunicorn -w 2 -b 0.0.0.0:3000 app:app
```
URL webhook: `https://domain.com/webhook`

## 3. Cấu hình bên SePay
- Vào SePay > Tích hợp Webhooks > Thêm webhooks.
- Điền URL ở trên, kiểu xác thực chọn **API Key** và nhập đúng `SEPAY_API_KEY`.
  SePay sẽ gửi header `Authorization: Apikey <KEY>`.
- Phản hồi thành công phải là HTTP 200/201 kèm `{"success": true}`.

## 4. Test nhanh
```
curl -X POST https://domain.com/webhook \
  -H "Content-Type: application/json" \
  -H "Authorization: Apikey doi_api_key_cua_ban" \
  -d '{"id":92704,"gateway":"Vietcombank","transactionDate":"2026-12-06 14:02:37",
       "accountNumber":"0123499999","code":null,"content":"HQMT DONATE",
       "transferType":"in","transferAmount":50000,"accumulated":19077000,
       "subAccount":null,"referenceCode":"MBVCB.3278907687","description":""}'
```
Gửi lại lần 2 sẽ không bị lưu trùng (cột `sepay_id` UNIQUE) nhưng vẫn trả `success: true`.

## Ghi chú
- `transferType = in` -> ghi vào `amount_in`; `out` -> `amount_out`.
- Toàn bộ payload gốc lưu ở cột `body` (JSON) để đối soát.
- Xử lý nghiệp vụ (đánh dấu đơn đã thanh toán, cộng tiền...) viết tại chỗ `TODO` trong code.

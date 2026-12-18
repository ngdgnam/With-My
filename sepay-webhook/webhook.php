<?php
/**
 * SePay webhook - PHP (PDO + MySQL)
 * Đặt file này lên hosting, ví dụ: https://domain.com/webhook.php
 * Khai báo URL đó trong SePay > Tích hợp Webhooks.
 */

// ====== CẤU HÌNH ======
$DB_HOST = getenv('DB_HOST') ?: '127.0.0.1';
$DB_NAME = getenv('DB_NAME') ?: 'sepay_webhook';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';
// API Key cấu hình bên SePay (kiểu xác thực "API Key"). Để trống = không kiểm tra.
$API_KEY = getenv('SEPAY_API_KEY') ?: 'DOI_API_KEY_CUA_BAN';

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

// ====== XÁC THỰC: Authorization: Apikey <KEY> ======
if ($API_KEY !== '') {
    $auth = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? (function_exists('getallheaders') ? (getallheaders()['Authorization'] ?? '') : '');
    $provided = trim(preg_replace('/^Apikey\s+/i', '', $auth));
    if (!hash_equals($API_KEY, $provided)) {
        respond(401, ['success' => false, 'message' => 'Unauthorized']);
    }
}

// ====== ĐỌC DỮ LIỆU ======
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data) || !isset($data['id'])) {
    respond(400, ['success' => false, 'message' => 'Invalid payload']);
}

$transferType = $data['transferType'] ?? 'in';
$amount       = (int)($data['transferAmount'] ?? 0);
$amountIn     = $transferType === 'in'  ? $amount : 0;
$amountOut    = $transferType === 'out' ? $amount : 0;

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $stmt = $pdo->prepare(
        'INSERT INTO transactions
         (sepay_id, gateway, transaction_date, account_number, sub_account, code,
          amount_in, amount_out, accumulated, content, reference_code, body)
         VALUES
         (:sepay_id, :gateway, :transaction_date, :account_number, :sub_account, :code,
          :amount_in, :amount_out, :accumulated, :content, :reference_code, :body)'
    );

    $stmt->execute([
        ':sepay_id'         => (int)$data['id'],
        ':gateway'          => $data['gateway'] ?? '',
        ':transaction_date' => $data['transactionDate'] ?? date('Y-m-d H:i:s'),
        ':account_number'   => $data['accountNumber'] ?? null,
        ':sub_account'      => $data['subAccount'] ?? null,
        ':code'             => $data['code'] ?? null,
        ':amount_in'        => $amountIn,
        ':amount_out'       => $amountOut,
        ':accumulated'      => (int)($data['accumulated'] ?? 0),
        ':content'          => $data['content'] ?? null,
        ':reference_code'   => $data['referenceCode'] ?? null,
        ':body'             => $raw,
    ]);

    // ====== TODO: xử lý nghiệp vụ tại đây ======
    // Ví dụ: tìm đơn hàng theo $data['code'] hoặc trong $data['content'],
    // nếu $amountIn >= số tiền đơn thì đánh dấu "đã thanh toán".

    respond(200, ['success' => true]);
} catch (PDOException $e) {
    // Trùng sepay_id (SePay gửi lại) -> coi như đã xử lý
    if ((int)($e->errorInfo[1] ?? 0) === 1062) {
        respond(200, ['success' => true, 'message' => 'Duplicate, ignored']);
    }
    error_log('SePay webhook error: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Server error']);
}

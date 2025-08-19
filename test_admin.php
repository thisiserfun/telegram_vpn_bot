<?php
include_once 'config.php';

$from_id = $_GET['id'] ?? '';

echo "<h3>تست سیستم ادمین</h3>";
echo "From ID تست: " . $from_id . "<br><br>";

// نمایش dev
echo "Dev ID: " . $config['dev'] . "<br><br>";

// نمایش همه ادمین ها
echo "<h4>لیست ادمین ها در دیتابیس:</h4>";
$admins = $sql->query("SELECT * FROM `admins`");
while($admin = $admins->fetch_assoc()) {
    echo "Chat ID: " . $admin['chat_id'] . "<br>";
    echo "Type: " . gettype($admin['chat_id']) . "<br><br>";
}

// چک کردن
$is_admin = false;
if ($from_id == $config['dev']) {
    echo "✅ شما DEV هستید<br>";
    $is_admin = true;
} else {
    $check = $sql->query("SELECT * FROM `admins` WHERE `chat_id` = '$from_id'");
    if ($check->num_rows > 0) {
        echo "✅ شما در لیست ادمین ها هستید<br>";
        $is_admin = true;
    } else {
        echo "❌ شما ادمین نیستید<br>";
    }
}

// تست با casting
echo "<br><h4>تست با تبدیل نوع:</h4>";
$check2 = $sql->query("SELECT * FROM `admins` WHERE `chat_id` = '".(string)$from_id."'");
echo "تعداد نتایج: " . $check2->num_rows . "<br>";
?>

<?php
// migrate_orders_user_id.php
// One-time utility: backfill addproduct.orders.user_id by matching login_system.users.fullname.
// PREVIEW FIRST. Click Run to apply.

session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') { die('Admins only'); }

$login = new mysqli('localhost','root','', 'login_system');
$ap = new mysqli('localhost','root','', 'addproduct');
if ($login->connect_error || $ap->connect_error) { die('DB error'); }

// Find names that map uniquely to exactly one user
$names = [];
$res = $login->query("SELECT fullname, COUNT(*) c FROM users GROUP BY fullname HAVING c=1");
while ($row = $res->fetch_assoc()) { $names[$row['fullname']] = true; }

// Preview pending rows
$pending = $ap->query("SELECT id, fullname FROM orders WHERE user_id IS NULL");
$preview = [];
while ($row = $pending->fetch_assoc()) {
  if (isset($names[$row['fullname']])) { $preview[] = $row; }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run'])) {
  $ap->begin_transaction();
  try {
    $stmt = $ap->prepare("UPDATE orders o JOIN login_system.users u ON u.fullname=o.fullname SET o.user_id=u.id WHERE o.user_id IS NULL");
    $stmt->execute();
    $aff = $stmt->affected_rows;
    $ap->commit();
    echo '<p>Migration complete. Rows updated: ' . (int)$aff . '</p>';
    echo '<p><a href="migrate_orders_user_id.php">Back</a></p>';
    exit;
  } catch (Throwable $e) {
    $ap->rollback();
    echo '<p style="color:red">Migration failed: '.htmlspecialchars($e->getMessage()).'</p>';
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Migrate Orders user_id (Preview)</title>
  <style>body{font-family:system-ui,Arial;padding:20px} table{border-collapse:collapse;width:100%} th,td{border:1px solid #ddd;padding:8px;text-align:left} th{background:#f7f7f7}</style>
</head>
<body>
  <h2>Migrate Orders.user_id (Preview)</h2>
  <p>This will set orders.user_id by matching users.fullname (only if the name maps to exactly one user). Legacy rows with ambiguous names are skipped.</p>
  <p>Rows that can be updated (preview): <?php echo count($preview); ?></p>
  <table>
    <thead><tr><th>Order ID</th><th>Fullname</th></tr></thead>
    <tbody>
      <?php foreach (array_slice($preview, 0, 200) as $r): ?>
        <tr><td><?php echo (int)$r['id']; ?></td><td><?php echo htmlspecialchars($r['fullname']); ?></td></tr>
      <?php endforeach; ?>
      <?php if (count($preview) === 0): ?><tr><td colspan="2">No eligible rows found.</td></tr><?php endif; ?>
    </tbody>
  </table>
  <form method="POST" onsubmit="return confirm('Run migration now? This will update orders.user_id where names uniquely match.');" style="margin-top:12px">
    <button name="run" value="1" type="submit">Run Migration</button>
  </form>
  <p style="margin-top:8px;color:#777">You can delete this file after running (migrate_orders_user_id.php).</p>
</body>
</html>

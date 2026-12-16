<?php
$refreshSeconds = isset($refreshInterval) ? max(2, (int)$refreshInterval) : 10;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Live snippet</title>
    <meta http-equiv="refresh" content="<?php echo $refreshSeconds; ?>">
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        body {
            margin: 0;
            background: transparent;
        }
    </style>
</head>
<body>
<?php echo $content; ?>
</body>
</html>

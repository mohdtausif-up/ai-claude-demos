<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'BizPage') ?></title>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
</head>
<body class="plain">
<main class="plain-box"><?= $content ?></main>
</body>
</html>

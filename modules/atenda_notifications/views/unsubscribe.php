<!doctype html>
<html lang="es">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Baja de avisos</title>
	<style>
		body { margin: 0; padding: 24px; font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #111; background: #fafafa; }
		main { max-width: 480px; margin: 48px auto; background: #fff; border: 1px solid #e3e3e3; border-radius: 8px; padding: 24px; }
		h1 { font-size: 20px; margin: 0 0 12px; }
		p { line-height: 1.5; color: #333; }
		button { font: inherit; padding: 10px 16px; border: 0; border-radius: 6px; background: #111; color: #fff; cursor: pointer; }
	</style>
</head>
<body>
<main>
	<h1><?= $state === 'done' ? 'Baja registrada' : ($state === 'confirm' ? 'Confirmar baja de avisos' : 'Enlace no válido') ?></h1>
	<p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
	<?php if ($state === 'confirm'): ?>
		<form method="post">
			<input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
			<button type="submit">Confirmar baja</button>
		</form>
	<?php endif; ?>
</main>
</body>
</html>

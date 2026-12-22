<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * @var string $title
 * @var string $intro
 * @var array{rows: array<int, array<string, mixed>>, total: int, page: int, limit: int, pages: int} $page
 * @var list<string> $problems
 * @var string $language
 * @var array<string, string> $labels
 */
?>
<!DOCTYPE html>
<html lang="<?php echo html_escape($language); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo html_escape((string) $title); ?></title>
	<style>
		body { font-family: system-ui, sans-serif; margin: 2rem; color: #1d1d1f; }
		table { border-collapse: collapse; width: 100%; margin-top: 1rem; }
		th, td { text-align: left; padding: .5rem .75rem; border-bottom: 1px solid #ddd; vertical-align: top; }
		code { font-size: .85em; word-break: break-all; }
		.ok { color: #0a7d32; }
		.bad { color: #b3261e; }
		.problems { border-left: 4px solid #b3261e; padding: .5rem 1rem; background: #fdf3f2; }
	</style>
</head>
<body>
	<h1><?php echo html_escape((string) $title); ?></h1>
	<p><?php echo html_escape((string) $intro); ?></p>

	<?php if ($problems !== []): ?>
		<div class="problems">
			<strong><?php echo html_escape((string) $labels['config_problems']); ?></strong>
			<ul>
				<?php foreach ($problems as $problem): ?>
					<li><?php echo html_escape($problem); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ($page['rows'] === []): ?>
		<p><?php echo html_escape((string) $labels['empty']); ?></p>
	<?php else: ?>
		<table>
			<thead>
				<tr>
					<th><?php echo html_escape((string) $labels['digest']); ?></th>
					<th><?php echo html_escape((string) $labels['date']); ?></th>
					<th><?php echo html_escape((string) $labels['actor']); ?></th>
					<th><?php echo html_escape((string) $labels['result']); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ($page['rows'] as $seal): ?>
				<tr>
					<td>
						<code><?php echo html_escape((string) $seal['digest']); ?></code><br>
						<small><?php echo html_escape((string) $seal['digest_algorithm']); ?></small>
					</td>
					<td><?php echo html_escape((string) $seal['created_at']); ?></td>
					<td>
						<?php echo $seal['actor_id'] === null
							? html_escape((string) $labels['actor_system'])
							: html_escape((string) $seal['actor_id']); ?>
					</td>
					<td>
						<?php $verification = $seal['verification']; ?>
						<span class="<?php echo $verification['verified'] === true ? 'ok' : 'bad'; ?>">
							<?php echo html_escape((string) $verification['message']); ?>
						</span>
						<?php if ($verification['gen_time'] !== null): ?>
							<br><small><?php echo html_escape((string) $verification['gen_time']); ?></small>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</body>
</html>

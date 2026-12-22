<!doctype html>
<html lang="<?php echo html_escape(substr((string) config_item('language'), 0, 2)); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo html_escape(lang('passkeys_register_title')); ?></title>
	<style>
		body { font-family: system-ui, sans-serif; margin: 2rem auto; max-width: 44rem; line-height: 1.5; }
		table { border-collapse: collapse; width: 100%; }
		th, td { text-align: left; padding: .4rem .5rem; border-bottom: 1px solid #ddd; }
		button, input { font: inherit; padding: .4rem .6rem; }
		.error { color: #a00; }
		.ok { color: #070; }
	</style>
</head>
<body>
<h1><?php echo html_escape(lang('passkeys_register_title')); ?></h1>
<p><?php echo html_escape(lang('passkeys_register_intro')); ?></p>

<p>
	<label for="name"><?php echo html_escape(lang('passkeys_register_name')); ?></label>
	<input id="name" maxlength="100" placeholder="<?php echo html_escape(lang('passkeys_register_name_help')); ?>">
	<button id="add" type="button"><?php echo html_escape(lang('passkeys_register_add')); ?></button>
</p>

<p id="status" role="status"></p>

<table>
	<thead>
	<tr>
		<th scope="col"><?php echo html_escape(lang('passkeys_register_name')); ?></th>
		<th scope="col"><?php echo html_escape(lang('passkeys_register_created')); ?></th>
		<th scope="col"><?php echo html_escape(lang('passkeys_register_last_used')); ?></th>
		<th scope="col"></th>
	</tr>
	</thead>
	<tbody id="rows"></tbody>
</table>

<script>
(() => {
	// Same directory the page was served from, so the endpoints work behind a
	// rewrite or under a subpath without a second source of truth for the base.
	const base = location.pathname.replace(/[^/]*$/, '');
	const rows = document.getElementById('rows');
	const status = document.getElementById('status');

	const b64uToBytes = (value) => {
		const raw = atob(String(value).replace(/-/g, '+').replace(/_/g, '/'));
		const bytes = new Uint8Array(raw.length);
		for (let i = 0; i < raw.length; i += 1) bytes[i] = raw.charCodeAt(i);
		return bytes;
	};

	const bytesToB64u = (buffer) => {
		const bytes = new Uint8Array(buffer);
		let raw = '';
		for (const byte of bytes) raw += String.fromCharCode(byte);
		return btoa(raw).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
	};

	const say = (text, ok) => {
		status.textContent = text;
		status.className = ok ? 'ok' : 'error';
	};

	const post = async (path, body) => {
		const response = await fetch(base + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body ?? {}),
		});
		return response.json();
	};

	const list = async () => {
		const response = await fetch(base + 'credentials', { credentials: 'same-origin' });
		const data = await response.json();
		rows.innerHTML = '';
		for (const credential of (data.response || [])) {
			const row = document.createElement('tr');
			row.innerHTML = '<td></td><td></td><td></td><td></td>';
			row.children[0].textContent = credential.name;
			row.children[1].textContent = credential.create_date || '';
			row.children[2].textContent = credential.last_used_at || '';
			if (credential.cloned_at) {
				row.children[2].textContent += ' — <?php echo html_escape(lang('passkeys_register_cloned')); ?>';
			}
			const remove = document.createElement('button');
			remove.type = 'button';
			remove.textContent = <?php echo json_encode(lang('passkeys_register_remove')); ?>;
			remove.addEventListener('click', async () => {
				const result = await post('delete_submit', { id: credential.id });
				say(result.status ? '' : result.message, !!result.status);
				await list();
			});
			row.children[3].appendChild(remove);
			rows.appendChild(row);
		}
		if (!rows.children.length) {
			const row = document.createElement('tr');
			const cell = document.createElement('td');
			cell.colSpan = 4;
			cell.textContent = <?php echo json_encode(lang('passkeys_register_empty')); ?>;
			row.appendChild(cell);
			rows.appendChild(row);
		}
	};

	document.getElementById('add').addEventListener('click', async () => {
		try {
			const options = await post('register_options', {});
			if (!options.status) return say(options.message, false);

			const publicKey = options.response.publicKey;
			publicKey.challenge = b64uToBytes(publicKey.challenge);
			publicKey.user.id = b64uToBytes(publicKey.user.id);
			publicKey.excludeCredentials = (publicKey.excludeCredentials || []).map((item) => ({ ...item, id: b64uToBytes(item.id) }));

			const created = await navigator.credentials.create({ publicKey });
			const stored = await post('register_submit', {
				challenge_id: options.response.challenge_id,
				name: document.getElementById('name').value,
				credential: {
					id: created.id,
					rawId: bytesToB64u(created.rawId),
					type: created.type,
					clientExtensionResults: created.getClientExtensionResults(),
					response: {
						clientDataJSON: bytesToB64u(created.response.clientDataJSON),
						attestationObject: bytesToB64u(created.response.attestationObject),
						transports: created.response.getTransports ? created.response.getTransports() : [],
					},
				},
			});

			if (!stored.status) return say(stored.message, false);
			say(<?php echo json_encode(lang('passkeys_register_done')); ?>, true);
			await list();
		} catch (error) {
			say(String(error && error.message ? error.message : error), false);
		}
	});

	list();
})();
</script>
</body>
</html>

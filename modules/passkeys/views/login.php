<!doctype html>
<html lang="<?php echo html_escape(substr((string) config_item('language'), 0, 2)); ?>">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo html_escape(lang('passkeys_login_title')); ?></title>
	<style>
		body { font-family: system-ui, sans-serif; margin: 2rem auto; max-width: 34rem; line-height: 1.5; }
		button, input { font: inherit; padding: .4rem .6rem; }
		.error { color: #a00; }
		.ok { color: #070; }
		fieldset { border: 1px solid #ddd; margin-bottom: 1rem; }
	</style>
</head>
<body>
<h1><?php echo html_escape(lang('passkeys_login_title')); ?></h1>
<p><?php echo html_escape(lang('passkeys_login_intro')); ?></p>

<p id="status" role="status"></p>

<fieldset>
	<legend><?php echo html_escape(lang('passkeys_login_button')); ?></legend>
	<label for="username"><?php echo html_escape(lang('passkeys_login_username')); ?></label>
	<input id="username" autocomplete="username webauthn" placeholder="<?php echo html_escape(lang('passkeys_login_username_help')); ?>">
	<button id="use-key" type="button"><?php echo html_escape(lang('passkeys_login_button')); ?></button>
</fieldset>

<fieldset id="password-step">
	<legend><?php echo html_escape(lang('passkeys_login_password')); ?></legend>
	<p id="password-hint"></p>
	<label for="identity"><?php echo html_escape(lang('passkeys_login_username')); ?></label>
	<input id="identity" autocomplete="username">
	<label for="password"><?php echo html_escape(lang('passkeys_login_password')); ?></label>
	<input id="password" type="password" autocomplete="current-password">
	<button id="use-password" type="button"><?php echo html_escape(lang('passkeys_login_password_button')); ?></button>
</fieldset>

<script>
(() => {
	// Same directory the page was served from, so the endpoints work behind a
	// rewrite or under a subpath without a second source of truth for the base.
	const base = location.pathname.replace(/[^/]*$/, '');
	const status = document.getElementById('status');
	const passwordStep = document.getElementById('password-step');
	let ticket = null;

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

	const askPassword = (hint, nextTicket) => {
		ticket = nextTicket;
		passwordStep.hidden = false;
		document.getElementById('password-hint').textContent = hint;
		document.getElementById('identity').value = document.getElementById('username').value;
		document.getElementById('password').focus();
	};

	document.getElementById('use-key').addEventListener('click', async () => {
		try {
			const username = document.getElementById('username').value.trim();
			const options = await post('login_options', username ? { username } : {});
			if (!options.status) return say(options.message, false);

			const publicKey = options.response.publicKey;
			publicKey.challenge = b64uToBytes(publicKey.challenge);
			publicKey.allowCredentials = (publicKey.allowCredentials || []).map((item) => ({ ...item, id: b64uToBytes(item.id) }));

			const assertion = await navigator.credentials.get({ publicKey });
			const result = await post('login_submit', {
				challenge_id: options.response.challenge_id,
				username: username || undefined,
				credential: {
					id: assertion.id,
					rawId: bytesToB64u(assertion.rawId),
					type: assertion.type,
					clientExtensionResults: assertion.getClientExtensionResults(),
					response: {
						clientDataJSON: bytesToB64u(assertion.response.clientDataJSON),
						authenticatorData: bytesToB64u(assertion.response.authenticatorData),
						signature: bytesToB64u(assertion.response.signature),
						userHandle: assertion.response.userHandle ? bytesToB64u(assertion.response.userHandle) : null,
					},
				},
			});

			if (!result.status) return say(result.message, false);

			if (result.response && result.response.next === 'password') {
				return askPassword(<?php echo json_encode(lang('passkeys_login_password_step')); ?>, result.response.ticket);
			}

			say(<?php echo json_encode(lang('passkeys_login_done')); ?>, true);
			window.location.reload();
		} catch (error) {
			say(String(error && error.message ? error.message : error), false);
		}
	});

	document.getElementById('use-password').addEventListener('click', async () => {
		const result = await post('password_submit', {
			ticket: ticket || undefined,
			username: document.getElementById('identity').value.trim(),
			password: document.getElementById('password').value,
		});

		if (!result.status) return say(result.message, false);

		say(<?php echo json_encode(lang('passkeys_login_done')); ?>, true);
		window.location.reload();
	});
})();
</script>
</body>
</html>

(() => {
    // Keep the optional wizard handoff local to this tab and the exact new site.
    const wizard = document.getElementById('syn-review-lite');
    const address = document.getElementById('mainwp_managesites_add_wpurl');
    const added = document.querySelector('[data-syn-added]');
    const intent = 'syn-review-lite';
    if (wizard && address) {
        const save = () => {
            try {
                sessionStorage.removeItem(intent);
                if (wizard.checked && !wizard.disabled) {
                    const path = address.value.trim().replace(/^https?:\/\//, '').replace(/\/$/, '');
                    sessionStorage.setItem(intent, JSON.stringify({path, at: Date.now()}));
                }
            } catch { /* The normal post-connect links remain available. */ }
        };
        wizard.addEventListener('change', save);
        address.addEventListener('input', save);
    }
    if (added) {
        try {
            const saved = JSON.parse(sessionStorage.getItem(intent));
            const path = added.dataset.synAdded.replace(/^https?:\/\//, '').replace(/\/$/, '');
            const link = added.querySelector('a[href*="product=admin-suite"]');
            if (link && saved?.path === path && Date.now() - saved.at < 600000) {
                const target = new URL(link.href);
                target.searchParams.set('setup', 'lite');
                link.href = target.href;
                link.textContent = 'Review Admin Suite Lite installation';
                sessionStorage.removeItem(intent);
            }
        } catch { /* Storage unavailable. */ }
    }
    const root = document.getElementById('syn-products');
    if (!root) return;
    const panel = root.querySelector('section'), status = root.querySelector('pre');
    const format = value => JSON.stringify(value, (k, v) => /checksum|token/.test(k) ? undefined : v, 2);
    const query = new URLSearchParams(window.location.search);
    if (query.get('setup') === 'lite' && root.dataset.product === 'admin-suite' && root.querySelector('option[value="install_lite"]')) {
        const selected = document.querySelector('[data-syn-id]');
        if (selected && selected.dataset.synId === query.get('target')) {
            selected.checked = true;
            root.querySelector('select').value = 'install_lite';
            status.textContent = 'Review the selected site, then preview the Lite installation.';
        }
    }
    let busy = false;
    async function run(work) {
        if (busy) return;
        busy = true;
        status.textContent = 'Checking…';
        try {
            const result = await work();
            status.textContent = typeof result === 'string' ? result : format(result);
        } catch (error) {
            status.textContent = error.message + ' · Check status before retrying.';
        } finally {
            busy = false;
        }
    }
    async function request(tool, args) {
        const body = new URLSearchParams({
            action: 'syn_products_manage', _ajax_nonce: root.dataset.nonce, tool,
            params: JSON.stringify({product: root.dataset.product, ...args})
        });
        const response = await fetch(window.ajaxurl, {method: 'POST', body});
        const result = await response.json();
        if (!result.success) throw new Error(result.data || 'Request unavailable');
        return result.data;
    }
    async function change(tool, args) {
        const plan = await request(tool, {...args, dry_run: true});
        if (!plan.preview_token) throw new Error('Preview unavailable');
        const summary = plan.sites ? plan.sites.map(site => site.skipped
            ? '#' + site.site_id + ' skipped · ' + site.skipped
            : '#' + site.target.site_id + ' ' + site.target.site + ' · ' + site.operation + ' ' + (site.package_version || '')
        ).join('\n') : format(plan);
        if (!window.confirm('Confirm changes for ' + root.dataset.product + '?\n' + summary)) return 'Cancelled';
        return request(tool, {...args, confirm: true, preview_token: plan.preview_token});
    }
    function button(row, name, handler) {
        const el = document.createElement('button');
        el.type = 'button';
        el.className = 'button';
        el.textContent = name;
        el.onclick = () => run(handler);
        row.append(' ', el);
    }
    function line(label) {
        const row = document.createElement('p');
        row.textContent = label;
        panel.append(row);
        return row;
    }
    async function show(site_id) {
        panel.replaceChildren();
        root.scrollIntoView({block: 'center'});
        const state = await request('list-modules', {site_id});
        const saved = await request('list-profiles', {});
        line('#' + site_id + ' · ' + state.target.site + ' · Pro ' + state.version);
        for (const [module, item] of Object.entries(state.modules)) {
            const row = line(module + (item.enabled ? ' · Enabled' : ' · Disabled'));
            button(row, item.enabled ? 'Disable' : 'Enable', async () => {
                const result = await change('set-module', {site_id, module, enabled: !item.enabled});
                await show(site_id);
                return result.outcome || result;
            });
            if (!item.enabled) continue;
            for (const field of item.fields) {
                const fieldRow = line(field);
                button(fieldRow, 'Read', () => request('get-setting', {site_id, field}));
                for (const value of [true, false]) {
                    button(fieldRow, value ? 'Turn on' : 'Turn off', () => change('update-setting', {site_id, field, value}));
                }
                button(fieldRow, 'Save as profile', async () => {
                    const profile = window.prompt('Profile name · lowercase letters, digits, - or _ · start with a letter');
                    if (!profile) return 'Cancelled';
                    const result = await change('profile', {site_id, profile, operation: 'capture', field});
                    await show(site_id);
                    return result;
                });
            }
        }
        for (const [profile, data] of Object.entries(saved.profiles)) {
            const row = line(profile + ' · ' + data.field + ' = ' + data.value);
            button(row, 'Apply', () => change('profile', {site_id, profile, operation: 'apply'}));
            button(row, 'Delete', async () => {
                const result = await change('profile', {profile, operation: 'delete'});
                await show(site_id);
                return result;
            });
        }
        return '';
    }
    document.querySelectorAll('[data-syn-manage]').forEach(el => {
        el.onclick = () => run(() => show(Number(el.dataset.synManage)));
    });
    root.querySelector('#syn-batch').onclick = () => run(() => {
        const site_ids = Array.from(document.querySelectorAll('[data-syn-id]:checked'), el => Number(el.dataset.synId));
        if (!site_ids.length || site_ids.length > 10) return 'Select 1–10 eligible sites.';
        return change('bulk-onboard', {site_ids, operation: root.querySelector('select').value});
    });
})();

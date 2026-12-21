// Run: node --test tests/js/
// Loads js/pubreadyComments.js against a stand-in for OJS's window.pkp and
// checks that it adds the entry to the workflow header (the extension point
// documented in ui-library pages/workflow/WorkflowPage.mdx) and that the
// entry only shows what the plugin's summary endpoint allows.
import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const source = readFileSync(new URL('../../js/pubreadyComments.js', import.meta.url), 'utf8');

function ref(value) {
	return {value};
}

function load({fetchImpl} = {}) {
	const components = {};
	const storeExtenders = {};
	const pkp = {
		context: {pageBaseUrl: 'https://ojs.example/index.php/jnl/'},
		registry: {
			registerComponent(name, component) {
				components[name] = component;
			},
			storeExtend(name, fn) {
				storeExtenders[name] = fn;
			},
		},
		modules: {
			vue: {ref, computed: (fn) => ({get value() { return fn(); }}), onMounted: (fn) => fn()},
			useLocalize: {useLocalize: () => ({t: (key, params) => (params ? `${key}:${JSON.stringify(params)}` : key)})},
		},
	};
	const sandbox = {
		pkp,
		fetch: fetchImpl ?? (async () => { throw new Error('no fetch expected'); }),
		AbortController,
		setTimeout,
		clearTimeout,
		console,
	};
	vm.createContext(sandbox);
	vm.runInContext(source, sandbox);
	return {components, storeExtenders, pkp};
}

function workflowStore() {
	const fns = {getHeaderItems: () => [{component: 'WorkflowActionButton', props: {label: 'Library'}}]};
	return {
		fns,
		store: {
			extender: {
				extendFn(name, extending) {
					const original = fns[name];
					fns[name] = (...args) => extending(original(...args), ...args);
				},
			},
		},
	};
}

test('registers the entry component and extends the workflow header', () => {
	const {components, storeExtenders} = load();
	assert.ok(components.XmlEditorPubreadyComments, 'component registered');
	assert.equal(typeof storeExtenders.workflow, 'function', 'extends the workflow store');

	const {fns, store} = workflowStore();
	storeExtenders.workflow({store});
	const items = fns.getHeaderItems({submission: {id: 42}});
	assert.equal(items.length, 2, 'core items are kept');
	assert.equal(items[0].component, 'WorkflowActionButton');
	assert.deepEqual(JSON.parse(JSON.stringify(items[1])), {component: 'XmlEditorPubreadyComments', props: {submissionId: 42}});
});

test('adds nothing while the submission is not loaded', () => {
	const {storeExtenders} = load();
	const {fns, store} = workflowStore();
	storeExtenders.workflow({store});
	assert.equal(fns.getHeaderItems({submission: null}).length, 1);
});

async function mount(response) {
	const calls = [];
	const {components} = load({
		fetchImpl: async (url, options) => {
			calls.push({url, options});
			if (response instanceof Error) {
				throw response;
			}
			return {ok: response.status === 200, status: response.status, json: async () => response.body};
		},
	});
	const component = components.XmlEditorPubreadyComments;
	const state = component.setup({submissionId: 42});
	await state.loaded;
	return {state, calls, component};
}

test('fetches the summary from the plugin page, same origin, with a timeout', async () => {
	const {calls} = await mount({status: 200, body: {visible: true, openCount: 2, url: 'https://ojs.example/index.php/jnl/xmlEditor/comments/42'}});
	assert.equal(calls.length, 1);
	assert.equal(calls[0].url, 'https://ojs.example/index.php/jnl/xmlEditor/commentsSummary/42');
	assert.equal(calls[0].options.credentials, 'same-origin');
	assert.ok(calls[0].options.signal, 'aborts on timeout');
});

test('shows the link with the open count', async () => {
	const {state} = await mount({status: 200, body: {visible: true, openCount: 2, url: 'https://ojs.example/index.php/jnl/xmlEditor/comments/42'}});
	assert.equal(state.visible.value, true);
	assert.equal(state.href.value, 'https://ojs.example/index.php/jnl/xmlEditor/comments/42');
	assert.equal(state.label.value, 'plugins.generic.xmlEditor.comments.entry.count:{"count":2}');
});

test('shows the link without a count when pubReady did not answer', async () => {
	const {state} = await mount({status: 200, body: {visible: true, openCount: null, url: 'https://ojs.example/index.php/jnl/xmlEditor/comments/42'}});
	assert.equal(state.visible.value, true);
	assert.equal(state.label.value, 'plugins.generic.xmlEditor.comments.entry');
});

test('stays hidden when the user may not see the comments or the call fails', async () => {
	for (const response of [
		{status: 200, body: {visible: false, openCount: null}},
		{status: 403, body: {}},
		{status: 200, body: {visible: true, openCount: 1, url: 'javascript:alert(1)'}},
		{status: 200, body: {visible: true, openCount: 1, url: 'https://evil.example/x'}},
		new Error('network'),
	]) {
		const {state} = await mount(response);
		assert.equal(state.visible.value, false, JSON.stringify(response));
	}
});

test('the template binds text only (no v-html)', () => {
	const {components} = load();
	assert.doesNotMatch(components.XmlEditorPubreadyComments.template, /v-html/);
});

/**
 * @file plugins/generic/xmlEditor/js/pubreadyComments.js
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @brief "pubReady comments (N open)" in the header of the OJS 3.6 workflow
 *  modal, for authors and editors alike. Uses the documented extension point
 *  of the workflow Pinia store (ui-library WorkflowPage.mdx: getHeaderItems).
 *
 *  The browser never talks to pubReady. It asks the plugin's own page
 *  xmlEditor/commentsSummary/{id}, which checks the user's rights first and
 *  answers {visible, openCount, url}. Anything unexpected hides the entry.
 *  No build step: a template string, like core's URN plugin components.
 */
(function () {
	var SUMMARY_TIMEOUT_MS = 3000;

	pkp.registry.registerComponent('XmlEditorPubreadyComments', {
		name: 'XmlEditorPubreadyComments',
		props: {
			submissionId: {type: Number, required: true},
		},
		template:
			'<a v-if="visible" class="pkpButton" :href="href">{{ label }}</a>',
		setup: function (props) {
			var vue = pkp.modules.vue;
			var t = pkp.modules.useLocalize.useLocalize().t;
			var base = pkp.context.pageBaseUrl;

			var visible = vue.ref(false);
			var href = vue.ref('');
			var openCount = vue.ref(null);
			var label = vue.computed(function () {
				return openCount.value === null
					? t('plugins.generic.xmlEditor.comments.entry')
					: t('plugins.generic.xmlEditor.comments.entry.count', {count: openCount.value});
			});

			function load() {
				var controller = new AbortController();
				var timer = setTimeout(function () {
					controller.abort();
				}, SUMMARY_TIMEOUT_MS);
				return fetch(base + 'xmlEditor/commentsSummary/' + encodeURIComponent(String(props.submissionId)), {
					credentials: 'same-origin',
					headers: {Accept: 'application/json'},
					signal: controller.signal,
				})
					.then(function (response) {
						return response.ok ? response.json() : null;
					})
					.then(function (data) {
						// Only a link back into this OJS is ever rendered.
						if (!data || data.visible !== true || typeof data.url !== 'string' || data.url.indexOf(base) !== 0) {
							return;
						}
						href.value = data.url;
						openCount.value = Number.isInteger(data.openCount) && data.openCount >= 0 ? data.openCount : null;
						visible.value = true;
					})
					.catch(function () {
						visible.value = false;
					})
					.finally(function () {
						clearTimeout(timer);
					});
			}

			var loaded = load();

			return {visible: visible, href: href, label: label, loaded: loaded};
		},
	});

	pkp.registry.storeExtend('workflow', function (piniaContext) {
		piniaContext.store.extender.extendFn('getHeaderItems', function (items, args) {
			if (!args || !args.submission || !args.submission.id) {
				return items;
			}
			return items.concat([
				{component: 'XmlEditorPubreadyComments', props: {submissionId: args.submission.id}},
			]);
		});
	});
})();

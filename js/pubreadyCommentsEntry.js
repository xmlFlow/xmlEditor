/**
 * @file plugins/generic/xmlEditor/js/pubreadyCommentsEntry.js
 *
 * Adds "pubReady comments (N open)" to the header of the OJS 3.5 workflow
 * (author and editor view). OJS 3.5 renders the workflow with Vue; its Pinia
 * store "workflow" exposes getHeaderItems as an extension point
 * (lib/ui-library/src/pages/workflow/WorkflowPage.mdx). Plain JS with a string
 * template on purpose: OJS ships Vue's full build, so no build step is needed.
 *
 * The count comes from the plugin's own page handler, which checks that the
 * user is an author or editor of the submission and answers show:false
 * otherwise; on any failure the entry is not shown (or shown without a count).
 * Labels are set by the server in window.xmlEditorPubreadyComments.
 */
(function () {
	'use strict';

	var config = window.xmlEditorPubreadyComments;
	if (!config || !window.pkp || !pkp.registry || !pkp.modules || !pkp.modules.vue) {
		return;
	}
	var vue = pkp.modules.vue;

	function urlFor(template, submissionId) {
		return template.replace('__SUBMISSION_ID__', encodeURIComponent(String(submissionId)));
	}

	pkp.registry.registerComponent('XmlEditorPubreadyCommentsLink', {
		props: {
			submissionId: {type: Number, required: true},
		},
		setup: function (props) {
			var state = vue.reactive({show: false, openCount: null});

			fetch(urlFor(config.countUrl, props.submissionId), {
				credentials: 'same-origin',
				headers: {Accept: 'application/json'},
			})
				.then(function (response) {
					return response.ok ? response.json() : null;
				})
				.then(function (json) {
					var content = json && json.status === true ? json.content : null;
					if (!content || content.show !== true) {
						return;
					}
					state.openCount =
						typeof content.openCount === 'number' && content.openCount >= 0
							? content.openCount
							: null;
					state.show = true;
				})
				.catch(function () {
					// pubReady or OJS unreachable: the workflow page stays as it is.
				});

			var label = vue.computed(function () {
				return state.openCount === null
					? config.labels.plain
					: config.labels.withCount.replace('__COUNT__', String(state.openCount));
			});
			var href = vue.computed(function () {
				return urlFor(config.pageUrl, props.submissionId);
			});

			return {state: state, label: label, href: href};
		},
		// Text binding only: Vue escapes it.
		template:
			'<a v-if="state.show" class="pkpButton" :href="href">{{ label }}</a>',
	});

	pkp.registry.storeExtend('workflow', function (piniaContext) {
		piniaContext.store.extender.extendFn('getHeaderItems', function (items, args) {
			var submissionId = args && args.submission ? Number(args.submission.id) : NaN;
			if (!Number.isInteger(submissionId) || submissionId < 1) {
				return items;
			}
			return (items || []).concat([
				{
					component: 'XmlEditorPubreadyCommentsLink',
					props: {submissionId: submissionId},
				},
			]);
		});
	});
})();

{**
 * plugins/generic/xmlEditor/templates/commentsSettingsForm.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * pubReady comments settings. The secret field is write-only: it never
 * carries a value back to the browser.
 *}
<script>
	$(function() {ldelim}
		$('#xmlEditorCommentsSettings').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<form class="pkp_form" id="xmlEditorCommentsSettings" method="post" action="{url router=PKP\core\PKPApplication::ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="pubreadyComments" save=true}">
	{csrf}
	{include file="controllers/notification/inPlaceNotification.tpl" notificationId="xmlEditorCommentsSettingsNotification"}
	{include file="common/formErrors.tpl"}

	<p>{translate key="plugins.generic.xmlEditor.comments.settings.description"}</p>

	{fbvFormArea id="xmlEditorCommentsSettingsArea"}
		{fbvFormSection label="plugins.generic.xmlEditor.comments.settings.baseUrl" description="plugins.generic.xmlEditor.comments.settings.baseUrl.description"}
			{fbvElement type="text" id="pubreadyBaseUrl" value=$pubreadyBaseUrl maxlength="255" size=$fbvStyles.size.MEDIUM}
		{/fbvFormSection}
		{fbvFormSection label="plugins.generic.xmlEditor.comments.settings.journalId" description="plugins.generic.xmlEditor.comments.settings.journalId.description"}
			{fbvElement type="text" id="pubreadyJournalId" value=$pubreadyJournalId maxlength="64" size=$fbvStyles.size.MEDIUM}
		{/fbvFormSection}
		{fbvFormSection label="plugins.generic.xmlEditor.comments.settings.secret"}
			<p class="description">
				{if $hasSecret}
					{translate key="plugins.generic.xmlEditor.comments.settings.secret.stored"}
				{else}
					{translate key="plugins.generic.xmlEditor.comments.settings.secret.description"}
				{/if}
			</p>
			<input type="password" id="pubreadyCommentsSecret" name="pubreadyCommentsSecret" maxlength="64" autocomplete="new-password" spellcheck="false" aria-describedby="pubreadyCommentsSecret-help">
			<p class="description" id="pubreadyCommentsSecret-help">{translate key="plugins.generic.xmlEditor.comments.settings.secret.help"}</p>
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons}
</form>

{**
 * templates/metadataForm.tpl
 *
 * Copyright (c) 2014-2025 Simon Fraser University
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * JATS XML Metadata Update Form
 *}
<script type="text/javascript">
	$(function() {ldelim}
		$('#jatsMetadataForm').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim})
</script>

<form class="pkp_form" id="jatsMetadataForm" method="post" action="{url op="metadataForm" submissionId=$submissionId stageId=$stageId submissionFileId=$submissionFileId}">
	{csrf}
	<input type="hidden" name="save" value="1"/>

	<p class="description">{translate key="plugins.generic.xmlEditor.metadataForm.description"}</p>

	{fbvFormArea id="jatsMetadataFormArea"}

	{fbvFormSection title="plugins.generic.xmlEditor.metadataForm.selectMetadataTypes" list="true"}
		<p class="description">{translate key="plugins.generic.xmlEditor.metadataForm.selectMetadataTypesDescription"}</p>
		{fbvElement type="checkbox" id="updateJournalMeta" name="updateJournalMeta" checked=true label="plugins.generic.xmlEditor.metadataForm.journalMetadata"}
		{fbvElement type="checkbox" id="updateIssueMeta" name="updateIssueMeta" checked=true label="plugins.generic.xmlEditor.metadataForm.issueMetadata"}
		{fbvElement type="checkbox" id="updateArticleMeta" name="updateArticleMeta" checked=true label="plugins.generic.xmlEditor.metadataForm.articleMetadata"}
	{/fbvFormSection}

	{fbvFormSection title="plugins.generic.xmlEditor.metadataForm.articleMetadataOptions" list="true"}
		<p class="description">{translate key="plugins.generic.xmlEditor.metadataForm.articleMetadataOptionsDescription"}</p>
		{fbvElement type="checkbox" id="updateTitle" name="updateTitle" checked=true label="plugins.generic.xmlEditor.metadataForm.articleTitle"}
		{fbvElement type="checkbox" id="updateAuthors" name="updateAuthors" checked=true label="plugins.generic.xmlEditor.metadataForm.authorsAffiliations"}
		{fbvElement type="checkbox" id="updateAbstract" name="updateAbstract" checked=true label="plugins.generic.xmlEditor.metadataForm.abstract"}
		{fbvElement type="checkbox" id="updateKeywords" name="updateKeywords" checked=true label="plugins.generic.xmlEditor.metadataForm.keywords"}
		{fbvElement type="checkbox" id="updateCategories" name="updateCategories" checked=true label="plugins.generic.xmlEditor.metadataForm.categories"}
		{fbvElement type="checkbox" id="updatePubDate" name="updatePubDate" checked=true label="plugins.generic.xmlEditor.metadataForm.publicationDate"}
		{fbvElement type="checkbox" id="updateHistory" name="updateHistory" checked=true label="plugins.generic.xmlEditor.metadataForm.publicationHistory"}
		{fbvElement type="checkbox" id="updateCopyrightHolder" name="updateCopyrightHolder" checked=true label="plugins.generic.xmlEditor.metadataForm.copyrightHolder"}
		{fbvElement type="checkbox" id="updateLicense" name="updateLicense" checked=true label="plugins.generic.xmlEditor.metadataForm.licensePermissions"}
		{fbvElement type="checkbox" id="updateDOI" name="updateDOI" checked=true label="plugins.generic.xmlEditor.metadataForm.doi"}
	{/fbvFormSection}

	{fbvFormSection title="plugins.generic.xmlEditor.metadataForm.pageNumbers"}
		{fbvElement type="text" label="plugins.generic.xmlEditor.metadataForm.firstPage" name="firstPage" id="firstPage" maxlength="10" inline=true size=$fbvStyles.size.SMALL}
		{fbvElement type="text" label="plugins.generic.xmlEditor.metadataForm.lastPage" name="lastPage" id="lastPage" maxlength="10" inline=true size=$fbvStyles.size.SMALL}
	{/fbvFormSection}

	{fbvFormSection}
		{fbvElement type="text" label="plugins.generic.xmlEditor.metadataForm.datePublished" name="datePublished" id="datePublished" value=$datePublished maxlength="10" inline=true size=$fbvStyles.size.MEDIUM}
	{/fbvFormSection}

	{/fbvFormArea}

	{fbvFormButtons submitText="common.continue"}
</form>

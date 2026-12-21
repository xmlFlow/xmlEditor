{**
 * templates/settingsForm.tpl
 *
 * Copyright (c) 2014-2024 Simon Fraser University
 * Copyright (c) 2003-2024 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * XML Editor plugin settings form
 *}

<script>
	$(function() {ldelim}
		$('#xmlEditorSettings').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<style>
	.xmleditor-sync-status {
		display: flex;
		align-items: center;
		gap: 10px;
		padding: 12px 16px;
		background: #f8f9fa;
		border: 1px solid #dee2e6;
		border-radius: 6px;
		margin-bottom: 20px;
	}
	.xmleditor-sync-status.synced {
		background: #d4edda;
		border-color: #c3e6cb;
	}
	.xmleditor-sync-status.not-synced {
		background: #fff3cd;
		border-color: #ffeeba;
	}
	.xmleditor-ojs-logo {
		width: 24px;
		height: 24px;
		flex-shrink: 0;
	}
	.xmleditor-sync-info {
		flex-grow: 1;
	}
	.xmleditor-sync-label {
		font-weight: 600;
		color: #155724;
		display: flex;
		align-items: center;
		gap: 6px;
	}
	.xmleditor-sync-status.not-synced .xmleditor-sync-label {
		color: #856404;
	}
	.xmleditor-sync-date {
		font-size: 0.875em;
		color: #6c757d;
		margin-top: 2px;
	}
	.xmleditor-sync-btn {
		display: inline-flex;
		align-items: center;
		gap: 6px;
		padding: 8px 16px;
		background: #007bff;
		color: white;
		border: none;
		border-radius: 4px;
		cursor: pointer;
		font-size: 0.875em;
		transition: background 0.2s;
	}
	.xmleditor-sync-btn:hover {
		background: #0056b3;
	}
	.xmleditor-sync-btn:disabled {
		background: #6c757d;
		cursor: not-allowed;
	}
	.xmleditor-sync-btn .spinner {
		display: none;
		width: 14px;
		height: 14px;
		border: 2px solid #ffffff;
		border-top-color: transparent;
		border-radius: 50%;
		animation: spin 0.8s linear infinite;
	}
	.xmleditor-sync-btn.loading .spinner {
		display: inline-block;
	}
	.xmleditor-sync-btn.loading .btn-text {
		display: none;
	}
	@keyframes spin {
		to { transform: rotate(360deg); }
	}
	.xmleditor-metadata-preview {
		margin-top: 15px;
		padding: 15px;
		background: #fff;
		border: 1px solid #dee2e6;
		border-radius: 6px;
	}
	.xmleditor-metadata-preview h4 {
		margin: 0 0 10px 0;
		font-size: 0.95em;
		color: #495057;
	}
	.xmleditor-metadata-grid {
		display: grid;
		grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
		gap: 10px;
	}
	.xmleditor-metadata-item {
		padding: 8px;
		background: #f8f9fa;
		border-radius: 4px;
	}
	.xmleditor-metadata-item label {
		display: block;
		font-size: 0.75em;
		color: #6c757d;
		text-transform: uppercase;
		margin-bottom: 2px;
	}
	.xmleditor-metadata-item span {
		font-size: 0.9em;
		color: #212529;
		word-break: break-word;
	}
	.xmleditor-metadata-item span.empty {
		color: #adb5bd;
		font-style: italic;
	}
</style>

<form class="pkp_form" id="xmlEditorSettings" method="post" action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}">
	{csrf}

	{fbvFormArea id="xmlEditorSyncArea" title="plugins.generic.xmlEditor.settings.sync"}
		<div class="xmleditor-sync-status {if $syncStatus.isSynced}synced{else}not-synced{/if}">
			<svg class="xmleditor-ojs-logo" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">
				<circle cx="50" cy="50" r="45" fill="#002855"/>
				<text x="50" y="62" text-anchor="middle" fill="white" font-family="Arial, sans-serif" font-size="28" font-weight="bold">OJS</text>
			</svg>
			<div class="xmleditor-sync-info">
				<div class="xmleditor-sync-label">
					{if $syncStatus.isSynced}
						<svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
							<path d="M13.78 4.22a.75.75 0 010 1.06l-7.25 7.25a.75.75 0 01-1.06 0L2.22 9.28a.75.75 0 011.06-1.06L6 10.94l6.72-6.72a.75.75 0 011.06 0z"/>
						</svg>
						{translate key="plugins.generic.xmlEditor.settings.ojsSynced"}
					{else}
						<svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor">
							<path d="M8 1a7 7 0 100 14A7 7 0 008 1zM7 4.75a.75.75 0 011.5 0v3.5a.75.75 0 01-1.5 0v-3.5zm.75 7.25a1 1 0 110-2 1 1 0 010 2z"/>
						</svg>
						{translate key="plugins.generic.xmlEditor.settings.notSynced"}
					{/if}
				</div>
				{if $syncStatus.formattedDate}
					<div class="xmleditor-sync-date">
						{translate key="plugins.generic.xmlEditor.settings.lastSynced"}: {$syncStatus.formattedDate}
					</div>
				{/if}
			</div>
			<button type="button" class="xmleditor-sync-btn" id="syncMetadataBtn">
				<span class="spinner"></span>
				<span class="btn-text">
					<svg width="14" height="14" viewBox="0 0 16 16" fill="currentColor">
						<path d="M8 3a5 5 0 00-4.546 2.914.5.5 0 01-.908-.418A6 6 0 0114 8a.5.5 0 01-1 0 5 5 0 00-5-5z"/>
						<path d="M8 13a5 5 0 004.546-2.914.5.5 0 01.908.418A6 6 0 012 8a.5.5 0 011 0 5 5 0 005 5z"/>
					</svg>
					{translate key="plugins.generic.xmlEditor.settings.syncNow"}
				</span>
			</button>
		</div>

		{if $journalMetadata}
			<div class="xmleditor-metadata-preview">
				<h4>{translate key="plugins.generic.xmlEditor.settings.syncedMetadata"}</h4>
				<div class="xmleditor-metadata-grid">
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.name"}</label>
						<span{if !$journalMetadata.name} class="empty"{/if}>{$journalMetadata.name|default:"-"|escape}</span>
					</div>
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.slug"}</label>
						<span{if !$journalMetadata.slug} class="empty"{/if}>{$journalMetadata.slug|default:"-"|escape}</span>
					</div>
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.urlPath"}</label>
						<span{if !$journalMetadata.urlPath} class="empty"{/if}>{$journalMetadata.urlPath|default:"-"|escape}</span>
					</div>
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.primaryLocale"}</label>
						<span{if !$journalMetadata.primaryLocale} class="empty"{/if}>{$journalMetadata.primaryLocale|default:"-"|escape}</span>
					</div>
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.onlineIssn"}</label>
						<span{if !$journalMetadata.onlineIssn} class="empty"{/if}>{$journalMetadata.onlineIssn|default:"-"|escape}</span>
					</div>
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.printIssn"}</label>
						<span{if !$journalMetadata.printIssn} class="empty"{/if}>{$journalMetadata.printIssn|default:"-"|escape}</span>
					</div>
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.publisher"}</label>
						<span{if !$journalMetadata.publisherInstitution} class="empty"{/if}>{$journalMetadata.publisherInstitution|default:"-"|escape}</span>
					</div>
					<div class="xmleditor-metadata-item">
						<label>{translate key="plugins.generic.xmlEditor.metadata.contactEmail"}</label>
						<span{if !$journalMetadata.contactEmail} class="empty"{/if}>{$journalMetadata.contactEmail|default:"-"|escape}</span>
					</div>
				</div>
			</div>
		{/if}
	{/fbvFormArea}

	{fbvFormArea id="xmlEditorConversionSettings" title="plugins.generic.xmlEditor.settings.conversion"}
		{fbvFormSection list="true"}
			{fbvElement type="checkbox" id="reorderReferences" value="1" checked=$reorderReferences label="plugins.generic.xmlEditor.settings.reorderReferences"}
			{fbvElement type="checkbox" id="splitReferences" value="1" checked=$splitReferences label="plugins.generic.xmlEditor.settings.splitReferences"}
			{fbvElement type="checkbox" id="processBrackets" value="1" checked=$processBrackets label="plugins.generic.xmlEditor.settings.processBrackets"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="xmlEditorSigningSettings" title="plugins.generic.xmlEditor.settings.signing"}
		{fbvFormSection list="true"}
			{fbvElement type="checkbox" id="signingNoticeEnabled" value="1" checked=$signingNoticeEnabled label="plugins.generic.xmlEditor.settings.signingNoticeEnabled"}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormArea id="xmlEditorPubreadySettings" title="plugins.generic.xmlEditor.settings.pubready"}
		<p>{translate key="plugins.generic.xmlEditor.settings.pubready.description"}</p>
		{fbvFormSection}
			{fbvElement type="text" id="pubreadyBaseUrl" value=$pubreadyBaseUrl label="plugins.generic.xmlEditor.settings.pubready.baseUrl" maxlength="255"}
		{/fbvFormSection}
		{fbvFormSection}
			{fbvElement type="text" id="pubreadyJournalId" value=$pubreadyJournalId label="plugins.generic.xmlEditor.settings.pubready.journalId" maxlength="64"}
		{/fbvFormSection}
		{fbvFormSection}
			{* Never pre-filled: a blank field keeps the stored secret. *}
			<label for="pubreadyCommentsSecret">{translate key="plugins.generic.xmlEditor.settings.pubready.secret"}</label>
			<input type="password" id="pubreadyCommentsSecret" name="pubreadyCommentsSecret" value="" autocomplete="new-password" maxlength="64" spellcheck="false" />
			{if $pubreadySecretStored}
				<p class="description">{translate key="plugins.generic.xmlEditor.settings.pubready.secretStored"}</p>
			{/if}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons}
</form>

<script>
document.getElementById('syncMetadataBtn').addEventListener('click', function() {
	var btn = this;
	btn.classList.add('loading');
	btn.disabled = true;

	var contextPath = '{$currentContext->getPath()|escape:javascript}';
	var baseUrl = '{$baseUrl|escape:javascript}';
	var apiUrl = baseUrl + '/index.php/' + contextPath + '/api/v1/xmlEditor/sync-metadata';

	fetch(apiUrl, {
		method: 'POST',
		headers: {
			'Content-Type': 'application/json',
			'X-Csrf-Token': '{csrf type="json"}'
		},
		credentials: 'same-origin'
	})
	.then(function(response) {
		return response.json();
	})
	.then(function(data) {
		btn.classList.remove('loading');
		btn.disabled = false;

		if (data.success) {
			// Reload page to show updated metadata
			window.location.reload();
		} else {
			alert('Sync failed: ' + (data.error || 'Unknown error'));
		}
	})
	.catch(function(error) {
		btn.classList.remove('loading');
		btn.disabled = false;
		alert('Sync failed: ' + error.message);
	});
});
</script>

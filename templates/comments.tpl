{**
 * plugins/generic/xmlEditor/templates/comments.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * The pubReady comments page of one submission, inside the OJS backend layout.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<h1 class="app__pageHeading">
		{$pageTitle|escape}
	</h1>
	<div class="app__contentPanel">
		{include file=$commentsListTemplate}
	</div>
{/block}

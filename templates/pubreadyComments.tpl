{**
 * templates/pubreadyComments.tpl
 *
 * The pubReady comments shared with the authors of one submission.
 * Every value from pubReady is plain text and escaped here. The page body is
 * inside backend.tpl's Vue app, so the content is marked v-pre: a "{{ }}" in a
 * comment must stay text, never become a Vue expression.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="xmlEditor__pubreadyComments" v-pre>

	<h1 class="app__pageHeading">{translate key="plugins.generic.xmlEditor.pubreadyComments.title"}</h1>
	<p>
		{translate key="plugins.generic.xmlEditor.pubreadyComments.submission"} {$submissionId|escape}{if $submissionTitle}: {$submissionTitle|escape}{/if}
	</p>

	{if $doneKey}
		<div class="xpc__notice xpc__notice--ok" role="status">{translate key=$doneKey}</div>
	{/if}
	{if $errorKey}
		<div class="xpc__notice xpc__notice--error" role="alert">{translate key=$errorKey}</div>
	{/if}

	{if !$configured}
		<p>{translate key="plugins.generic.xmlEditor.pubreadyComments.notConfigured"}</p>
	{elseif $unavailable}
		<div class="xpc__notice xpc__notice--error" role="alert">{translate key="plugins.generic.xmlEditor.pubreadyComments.unavailable"}</div>
		{if $keptText}
			<label for="xpcKeptText">{translate key="plugins.generic.xmlEditor.pubreadyComments.yourText"}</label>
			<textarea id="xpcKeptText" readonly>{$keptText|escape:"htmlall":"UTF-8"}</textarea>
		{/if}
	{elseif !$comments}
		<p>{translate key="plugins.generic.xmlEditor.pubreadyComments.none"}</p>
	{else}
		<p>{translate key="plugins.generic.xmlEditor.pubreadyComments.openCount" openCount=$openCount}</p>
		{foreach from=$comments item=comment}
			<section class="xpc__comment" aria-labelledby="xpc-{$comment.id|escape}">
				<h2 id="xpc-{$comment.id|escape}" class="xpc__meta">
					{if $comment.isOpen}
						<span class="xpc__status xpc__status--open">{translate key="plugins.generic.xmlEditor.pubreadyComments.status.open"}</span>
					{elseif $comment.status === 'wont_fix'}
						<span class="xpc__status xpc__status--closed">{translate key="plugins.generic.xmlEditor.pubreadyComments.status.wontFix"}</span>
					{else}
						<span class="xpc__status xpc__status--closed">{translate key="plugins.generic.xmlEditor.pubreadyComments.status.resolved"}</span>
					{/if}
					{$comment.authorName|escape}{if $comment.createdAt}, {$comment.createdAt|escape}{/if}
					{if $comment.sectionId} &middot; {translate key="plugins.generic.xmlEditor.pubreadyComments.section"} {$comment.sectionId|escape}{/if}
				</h2>
				{if $comment.quotedText}
					<blockquote class="xpc__quote">{$comment.quotedText|escape}</blockquote>
				{/if}
				<p class="xpc__text">{$comment.content|escape}</p>

				{if $comment.resolved}
					<p class="xpc__meta">
						{translate key="plugins.generic.xmlEditor.pubreadyComments.closedBy"}
						{if $comment.resolved.byName}{$comment.resolved.byName|escape}{/if}{if $comment.resolved.at}, {$comment.resolved.at|escape}{/if}
						{if $comment.resolved.viaOjs} ({translate key="plugins.generic.xmlEditor.pubreadyComments.viaOjs"}){/if}
					</p>
					{if $comment.resolved.note}<p class="xpc__text">{$comment.resolved.note|escape}</p>{/if}
				{/if}

				{if $comment.replies}
					<ul class="xpc__replies" aria-label="{translate key="plugins.generic.xmlEditor.pubreadyComments.replies"}">
						{foreach from=$comment.replies item=reply}
							<li>
								<p class="xpc__meta">
									{$reply.authorName|escape}{if $reply.createdAt}, {$reply.createdAt|escape}{/if}
									{if $reply.viaOjs} ({translate key="plugins.generic.xmlEditor.pubreadyComments.viaOjs"}){/if}
								</p>
								<p class="xpc__text">{$reply.content|escape}</p>
							</li>
						{/foreach}
					</ul>
				{/if}

				<div class="xpc__actions">
					<form method="post" action="{$actionUrl|escape}">
						{csrf}
						<input type="hidden" name="action" value="reply">
						<input type="hidden" name="commentId" value="{$comment.id|escape}">
						<label for="xpc-reply-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.pubreadyComments.reply"}</label>
						<textarea id="xpc-reply-{$comment.id|escape}" name="content" maxlength="{$maxContent|escape}" required>{if $keptAction === 'reply' && $keptCommentId === $comment.id}{$keptText|escape:"htmlall":"UTF-8"}{/if}</textarea>
						<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.pubreadyComments.sendReply"}</button>
					</form>

					{if $comment.isOpen}
						<form method="post" action="{$actionUrl|escape}">
							{csrf}
							<input type="hidden" name="action" value="resolve">
							<input type="hidden" name="commentId" value="{$comment.id|escape}">
							<label for="xpc-note-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.pubreadyComments.note"}</label>
							<textarea id="xpc-note-{$comment.id|escape}" name="note" maxlength="{$maxNote|escape}">{if $keptAction === 'resolve' && $keptCommentId === $comment.id}{$keptText|escape:"htmlall":"UTF-8"}{/if}</textarea>
							<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.pubreadyComments.resolve"}</button>
						</form>
					{else}
						<form method="post" action="{$actionUrl|escape}">
							{csrf}
							<input type="hidden" name="action" value="reopen">
							<input type="hidden" name="commentId" value="{$comment.id|escape}">
							<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.pubreadyComments.reopen"}</button>
						</form>
					{/if}
				</div>
			</section>
		{/foreach}
	{/if}
</div>
{/block}

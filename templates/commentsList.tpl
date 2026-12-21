{**
 * plugins/generic/xmlEditor/templates/commentsList.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Shared pubReady comments with their replies and the Reply / Resolve /
 * Reopen forms. Every value from pubReady is plain text and is escaped here,
 * without exception (pinned by CommentsTemplateTest). The page sits inside
 * backend.tpl's Vue app (#app), so the wrapper is v-pre: |escape leaves
 * "{{ }}" alone and Vue would otherwise run it as an expression.
 *}
<div class="xmlEditorComments" v-pre>
	{if $submissionTitle}
		<p class="xmlEditorComments__submission">{$submissionTitle|escape}</p>
	{/if}

	{if $commentsMessage}
		<p class="xmlEditorComments__message xmlEditorComments__message--{$commentsMessage.type|escape}" role="{if $commentsMessage.type == 'error'}alert{else}status{/if}">
			{translate key=$commentsMessage.key}
		</p>
	{/if}

	{if $commentsState == 'unconfigured'}
		<p>{translate key="plugins.generic.xmlEditor.comments.notConfigured"}</p>
	{elseif $commentsState != 'ok'}
		<p role="alert">{translate key="plugins.generic.xmlEditor.comments.unavailable"}</p>
	{elseif !$comments}
		<p>{translate key="plugins.generic.xmlEditor.comments.none"}</p>
	{else}
		<p>{translate key="plugins.generic.xmlEditor.comments.openCount" count=$openCount|escape}</p>
		{foreach from=$comments item=comment}
			<article class="xmlEditorComments__comment" id="comment-{$comment.id|escape}" aria-labelledby="comment-{$comment.id|escape}-heading">
				<h2 class="xmlEditorComments__heading" id="comment-{$comment.id|escape}-heading">
					{$comment.authorName|escape}
					<span class="xmlEditorComments__status">
						{if $comment.isOpen}
							{translate key="plugins.generic.xmlEditor.comments.status.open"}
						{elseif $comment.status == 'resolved'}
							{translate key="plugins.generic.xmlEditor.comments.status.resolved"}
						{else}
							{translate key="plugins.generic.xmlEditor.comments.status.wontFix"}
						{/if}
					</span>
				</h2>
				<p class="xmlEditorComments__meta">
					<time datetime="{$comment.createdAt|escape}">{$comment.createdAt|escape}</time>
					{if $comment.sectionId}
						· {translate key="plugins.generic.xmlEditor.comments.section"} {$comment.sectionId|escape}
					{/if}
				</p>
				{if $comment.quotedText}
					<blockquote class="xmlEditorComments__quote">{$comment.quotedText|escape}</blockquote>
				{/if}
				<p class="xmlEditorComments__content">{$comment.content|escape|nl2br}</p>

				{if $comment.resolved}
					<p class="xmlEditorComments__resolved">
						{if $comment.resolved.byName}
							{translate key="plugins.generic.xmlEditor.comments.resolvedBy" name=$comment.resolved.byName|escape}
						{/if}
						{if $comment.resolved.at}<time datetime="{$comment.resolved.at|escape}">{$comment.resolved.at|escape}</time>{/if}
						{if $comment.resolved.note}
							<br>{$comment.resolved.note|escape|nl2br}
						{/if}
					</p>
				{/if}

				{if $comment.replies}
					<ol class="xmlEditorComments__replies">
						{foreach from=$comment.replies item=reply}
							<li>
								<strong>{$reply.authorName|escape}</strong>
								{if $reply.viaOjs}({translate key="plugins.generic.xmlEditor.comments.viaOjs"}){/if}
								<time datetime="{$reply.createdAt|escape}">{$reply.createdAt|escape}</time>
								<p>{$reply.content|escape|nl2br}</p>
							</li>
						{/foreach}
					</ol>
				{/if}

				{assign var=keepHere value=($keep && $keep.commentId == $comment.id)}
				<form class="pkp_form xmlEditorComments__form" method="post" action="{url op="commentAction" path=$submissionId}">
					{csrf}
					<input type="hidden" name="commentId" value="{$comment.id|escape}">
					<input type="hidden" name="commentAction" value="reply">
					<label for="comment-{$comment.id|escape}-reply">{translate key="plugins.generic.xmlEditor.comments.reply"}</label>
					<textarea id="comment-{$comment.id|escape}-reply" name="content" rows="3" maxlength="{$maxContent|escape}" required>{if $keepHere}{$keep.content|escape}{/if}</textarea>
					<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.reply.submit"}</button>
				</form>

				{if $comment.isOpen}
					<form class="pkp_form xmlEditorComments__form" method="post" action="{url op="commentAction" path=$submissionId}">
						{csrf}
						<input type="hidden" name="commentId" value="{$comment.id|escape}">
						<input type="hidden" name="commentAction" value="resolve">
						<label for="comment-{$comment.id|escape}-note">{translate key="plugins.generic.xmlEditor.comments.note"}</label>
						<input type="text" id="comment-{$comment.id|escape}-note" name="note" maxlength="{$maxNote|escape}" value="{if $keepHere}{$keep.note|escape}{/if}">
						<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.resolve"}</button>
					</form>
				{else}
					<form class="pkp_form xmlEditorComments__form" method="post" action="{url op="commentAction" path=$submissionId}">
						{csrf}
						<input type="hidden" name="commentId" value="{$comment.id|escape}">
						<input type="hidden" name="commentAction" value="reopen">
						<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.reopen"}</button>
					</form>
				{/if}
			</article>
		{/foreach}
	{/if}
</div>

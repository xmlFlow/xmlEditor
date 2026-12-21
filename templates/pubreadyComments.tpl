{**
 * templates/pubreadyComments.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * The pubReady comments shared with the author of a submission, with Reply,
 * Resolve and Reopen. Every value comes from pubReady and is escaped; v-pre
 * keeps the backend's Vue app from evaluating {{ }} inside it.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<h1 class="app__pageHeading">
		{translate key="plugins.generic.xmlEditor.comments.title"}
	</h1>

	<div class="xmlEditor-pubready-page" v-pre>
		<p><a href="{$backUrl|escape}">{translate key="plugins.generic.xmlEditor.comments.back"}</a></p>
		<p><strong>{$submissionTitle|escape}</strong></p>

		{if $errorKey}
			<div class="xmlEditor-error" role="alert">{translate key=$errorKey|escape}</div>
		{/if}

		{if $unavailable}
			<p role="status">{translate key="plugins.generic.xmlEditor.comments.unavailable"}</p>
		{elseif !$comments}
			<p>{translate key="plugins.generic.xmlEditor.comments.none"}</p>
		{else}
			{foreach from=$comments item=comment}
				<section id="comment-{$comment.id|escape}" class="xmlEditor-comment{if !$comment.isOpen} xmlEditor-comment--closed{/if}" aria-labelledby="comment-heading-{$comment.id|escape}">
					<h2 id="comment-heading-{$comment.id|escape}" class="xmlEditor-comment__meta">
						{translate key="plugins.generic.xmlEditor.comments.status."|cat:$comment.status|escape}
						&middot; {$comment.authorName|escape}
						&middot; {$comment.createdAt|escape}
					</h2>
					{if $comment.sectionId}
						<p class="xmlEditor-comment__meta">{translate key="plugins.generic.xmlEditor.comments.section"}: {$comment.sectionId|escape}</p>
					{/if}
					{if $comment.quotedText != ''}
						<blockquote>{$comment.quotedText|escape}</blockquote>
					{/if}
					<p class="xmlEditor-comment__text">{$comment.content|escape}</p>

					{if $comment.resolved}
						<p class="xmlEditor-comment__meta">
							{translate key="plugins.generic.xmlEditor.comments.resolvedBy" name=$comment.resolved.byName|escape date=$comment.resolved.at|escape}
							{if $comment.resolved.viaOjs}({translate key="plugins.generic.xmlEditor.comments.viaOjs"}){/if}
						</p>
						{if $comment.resolved.note != ''}
							<p class="xmlEditor-comment__meta">{translate key="plugins.generic.xmlEditor.comments.resolvedNote"}: <span class="xmlEditor-comment__text">{$comment.resolved.note|escape}</span></p>
						{/if}
					{/if}

					{if $comment.replies}
						<h3 class="xmlEditor-comment__meta">{translate key="plugins.generic.xmlEditor.comments.replies"}</h3>
						<ol>
							{foreach from=$comment.replies item=reply}
								<li>
									<p class="xmlEditor-comment__meta">
										{$reply.authorName|escape} &middot; {$reply.createdAt|escape}
										{if $reply.viaOjs}({translate key="plugins.generic.xmlEditor.comments.viaOjs"}){/if}
									</p>
									<p class="xmlEditor-comment__text">{$reply.content|escape}</p>
								</li>
							{/foreach}
						</ol>
					{/if}

					<form method="post" action="{url page="xmlEditor" op="commentAction" path=$submissionId|escape}">
						{csrf}
						<input type="hidden" name="commentAction" value="reply" />
						<input type="hidden" name="commentId" value="{$comment.id|escape}" />
						<label for="reply-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.replyLabel"}</label>
						<textarea id="reply-{$comment.id|escape}" name="content" maxlength="5000" required>{if $keep.commentId == $comment.id}{$keep.content|escape}{/if}</textarea>
						<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.reply"}</button>
					</form>

					{if $comment.isOpen}
						<form method="post" action="{url page="xmlEditor" op="commentAction" path=$submissionId|escape}">
							{csrf}
							<input type="hidden" name="commentAction" value="resolve" />
							<input type="hidden" name="commentId" value="{$comment.id|escape}" />
							<label for="note-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.noteLabel"}</label>
							<textarea id="note-{$comment.id|escape}" name="note" maxlength="2000">{if $keep.commentId == $comment.id}{$keep.note|escape}{/if}</textarea>
							<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.resolve"}</button>
						</form>
					{else}
						<form method="post" action="{url page="xmlEditor" op="commentAction" path=$submissionId|escape}">
							{csrf}
							<input type="hidden" name="commentAction" value="reopen" />
							<input type="hidden" name="commentId" value="{$comment.id|escape}" />
							<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.reopen"}</button>
						</form>
					{/if}
				</section>
			{/foreach}
		{/if}
	</div>
{/block}

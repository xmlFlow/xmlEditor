{**
 * templates/pubreadyComments.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * The pubReady comments of one submission, with Reply, Resolve and Reopen.
 * Every value from pubReady is escaped; the list sits in a v-pre block so
 * text that looks like a Vue expression is shown, never evaluated.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<style>
		.xmlEditorComments__comment { border: 1px solid #ddd; border-radius: 4px; padding: 1rem; margin: 0 0 1rem; background: #fff; }
		.xmlEditorComments__comment--closed { background: #f7f7f7; }
		.xmlEditorComments__status { display: inline-block; font-weight: 700; padding: 0 0.5rem; border: 1px solid currentColor; border-radius: 3px; }
		.xmlEditorComments__quote { margin: 0.75rem 0; padding: 0.5rem 1rem; border-left: 4px solid #006798; background: #f3f8fb; }
		.xmlEditorComments__meta { color: #555; font-size: 0.875rem; }
		.xmlEditorComments__replies { list-style: none; margin: 0.75rem 0 0; padding: 0 0 0 1rem; border-left: 2px solid #ddd; }
		.xmlEditorComments__replies li { margin: 0 0 0.75rem; }
		.xmlEditorComments__form { margin-top: 0.75rem; }
		.xmlEditorComments__form textarea { width: 100%; box-sizing: border-box; }
		.xmlEditorComments__error { padding: 0.75rem 1rem; border-left: 4px solid #d00a0a; background: #fdf3f3; margin: 0 0 1rem; }
		.xmlEditorComments__notice { padding: 0.75rem 1rem; border-left: 4px solid #006798; background: #f3f8fb; margin: 0 0 1rem; }
	</style>

	<h1 class="app__pageHeading">{$pageTitle|escape}</h1>

	<div class="xmlEditorComments" v-pre>
		<p>
			{translate key="plugins.generic.xmlEditor.comments.forSubmission" id=$pubreadySubmissionId|escape}
			{if $pubreadySubmissionTitle}<strong>{$pubreadySubmissionTitle|escape}</strong>{/if}
			&middot; <a href="{$pubreadyBackUrl|escape}">{translate key="plugins.generic.xmlEditor.comments.back"}</a>
		</p>

		{if $pubreadyMessageKey}
			<div class="xmlEditorComments__error" role="alert">{translate key=$pubreadyMessageKey}</div>
		{/if}

		{if $pubreadyState === 'forbidden'}
			<div class="xmlEditorComments__error" role="alert">{translate key="plugins.generic.xmlEditor.comments.forbidden"}</div>
		{elseif $pubreadyState === 'off'}
			<div class="xmlEditorComments__notice" role="status">{translate key="plugins.generic.xmlEditor.comments.off"}</div>
		{elseif $pubreadyState === 'unavailable'}
			{if !$pubreadyMessageKey}
				<div class="xmlEditorComments__notice" role="status">{translate key="plugins.generic.xmlEditor.comments.unavailable"}</div>
			{/if}
		{elseif !$pubreadyComments}
			<p>{translate key="plugins.generic.xmlEditor.comments.none"}</p>
		{else}
			<p>{translate key="plugins.generic.xmlEditor.comments.openCount" count=$pubreadyOpenCount|escape}</p>

			{foreach from=$pubreadyComments item=comment}
				{assign var=keptHere value=($pubreadyKept.commentId === $comment.id)}
				<article id="comment-{$comment.id|escape}" class="xmlEditorComments__comment{if !$comment.isOpen} xmlEditorComments__comment--closed{/if}" aria-labelledby="comment-{$comment.id|escape}-head">
					<h2 id="comment-{$comment.id|escape}-head" class="xmlEditorComments__meta">
						<span class="xmlEditorComments__status">{translate key="plugins.generic.xmlEditor.comments.status.`$comment.status`"}</span>
						{$comment.authorName|escape}{if $comment.createdAt} &middot; {$comment.createdAt|escape} UTC{/if}
						{if $comment.sectionId} &middot; {translate key="plugins.generic.xmlEditor.comments.section"} {$comment.sectionId|escape}{/if}
					</h2>

					{if $comment.quotedText !== ''}
						<blockquote class="xmlEditorComments__quote">
							<span class="pkp_screen_reader">{translate key="plugins.generic.xmlEditor.comments.quoted"}</span>
							{$comment.quotedText|escape|nl2br}
						</blockquote>
					{/if}

					<p>{$comment.content|escape|nl2br}</p>

					{if $comment.resolved}
						<p class="xmlEditorComments__meta">
							{if $comment.resolved.byName}
								{translate key="plugins.generic.xmlEditor.comments.resolvedBy" name=$comment.resolved.byName|escape at=$comment.resolved.at|escape}
							{else}
								{translate key="plugins.generic.xmlEditor.comments.resolvedAt" at=$comment.resolved.at|escape}
							{/if}
							{if $comment.resolved.via === 'ojs'} ({translate key="plugins.generic.xmlEditor.comments.viaOjs"}){/if}
						</p>
						{if $comment.resolved.note}
							<p class="xmlEditorComments__meta">{translate key="plugins.generic.xmlEditor.comments.note"}: {$comment.resolved.note|escape|nl2br}</p>
						{/if}
					{/if}

					{if $comment.replies}
						<ul class="xmlEditorComments__replies" aria-label="{translate key="plugins.generic.xmlEditor.comments.replies"}">
							{foreach from=$comment.replies item=reply}
								<li>
									<div class="xmlEditorComments__meta">
										{$reply.authorName|escape}{if $reply.createdAt} &middot; {$reply.createdAt|escape} UTC{/if}{if $reply.via === 'ojs'} ({translate key="plugins.generic.xmlEditor.comments.viaOjs"}){/if}
									</div>
									<div>{$reply.content|escape|nl2br}</div>
								</li>
							{/foreach}
						</ul>
					{/if}

					<form class="xmlEditorComments__form" method="post" action="{$pubreadyActionUrl|escape}">
						{csrf}
						<input type="hidden" name="action" value="reply">
						<input type="hidden" name="commentId" value="{$comment.id|escape}">
						<label for="reply-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.reply"}</label>
						<textarea id="reply-{$comment.id|escape}" name="text" rows="3" maxlength="{$pubreadyMaxContent|escape}" required>{if $keptHere && $pubreadyKept.action === 'reply'}{$pubreadyKept.text|escape}{/if}</textarea>
						<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.reply.submit"}</button>
					</form>

					{if $comment.isOpen}
						<form class="xmlEditorComments__form" method="post" action="{$pubreadyActionUrl|escape}">
							{csrf}
							<input type="hidden" name="action" value="resolve">
							<input type="hidden" name="commentId" value="{$comment.id|escape}">
							<label for="note-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.resolveNote"}</label>
							<textarea id="note-{$comment.id|escape}" name="text" rows="2" maxlength="{$pubreadyMaxNote|escape}">{if $keptHere && $pubreadyKept.action === 'resolve'}{$pubreadyKept.text|escape}{/if}</textarea>
							<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.resolve"}</button>
						</form>
					{else}
						<form class="xmlEditorComments__form" method="post" action="{$pubreadyActionUrl|escape}">
							{csrf}
							<input type="hidden" name="action" value="reopen">
							<input type="hidden" name="commentId" value="{$comment.id|escape}">
							<button type="submit" class="pkpButton">{translate key="plugins.generic.xmlEditor.comments.reopen"}</button>
						</form>
					{/if}
				</article>
			{/foreach}
		{/if}
	</div>
{/block}

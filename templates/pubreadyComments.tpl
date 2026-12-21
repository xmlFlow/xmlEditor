{**
 * templates/pubreadyComments.tpl
 *
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * The pubReady comments shared with the author of a submission, with Reply,
 * Resolve and Reopen. Every value comes from pubReady and is escaped; v-pre
 * keeps the backend's Vue app from evaluating {{ }} inside it.
 *
 * Works without JavaScript: the tabs are links (?show=), each form sits in a
 * <details>. js/pubreadyComments.js only adds Cancel and keeps one form open.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
	<div class="xmlEditor-pubready-page" v-pre>
		<header class="xmlEditor-head">
			<a class="xmlEditor-back" href="{$backUrl|escape}"><span aria-hidden="true">&larr;</span> {translate key="plugins.generic.xmlEditor.comments.backTo" id=$submissionId|escape}</a>
			<div class="xmlEditor-head__title">
				<h1 class="app__pageHeading xmlEditor-head__h1">{translate key="plugins.generic.xmlEditor.comments.heading"}</h1>
				<span class="xmlEditor-badge">{translate key="plugins.generic.xmlEditor.comments.fromPubready"}</span>
			</div>
			<p class="xmlEditor-head__submission">{$submissionTitle|escape}</p>
		</header>

		{if $done}
			<div class="xmlEditor-notice xmlEditor-notice--success" role="status"><span aria-hidden="true" class="xmlEditor-notice__icon">&#10003;</span> {translate key="plugins.generic.xmlEditor.comments.done."|cat:$done|escape}</div>
		{/if}
		{if $errorKey}
			<div class="xmlEditor-error" role="alert">{translate key=$errorKey|escape}</div>
		{/if}

		<div class="xmlEditor-layout">
			<div class="xmlEditor-main">
				{if $unavailable}
					<div class="xmlEditor-empty"><p role="status">{translate key="plugins.generic.xmlEditor.comments.unavailable"}</p></div>
				{elseif !$comments}
					<div class="xmlEditor-empty"><p>{translate key="plugins.generic.xmlEditor.comments.none"}</p></div>
				{else}
					<nav class="xmlEditor-tabs" aria-label="{translate key="plugins.generic.xmlEditor.comments.tabs"}">
						<a class="xmlEditor-tab{if $show == 'open'} xmlEditor-tab--current{/if}" href="{url page="xmlEditor" op="comments" path=$submissionId|escape show="open"}"{if $show == 'open'} aria-current="page"{/if}>{translate key="plugins.generic.xmlEditor.comments.tab.open"} <span class="xmlEditor-tab__count">{$openTotal|escape}</span></a>
						<a class="xmlEditor-tab{if $show == 'resolved'} xmlEditor-tab--current{/if}" href="{url page="xmlEditor" op="comments" path=$submissionId|escape show="resolved"}"{if $show == 'resolved'} aria-current="page"{/if}>{translate key="plugins.generic.xmlEditor.comments.tab.resolved"} <span class="xmlEditor-tab__count">{$closedTotal|escape}</span></a>
					</nav>

					{if !$shownComments}
						<div class="xmlEditor-empty"><p>{if $show == 'open'}{translate key="plugins.generic.xmlEditor.comments.emptyOpen"}{else}{translate key="plugins.generic.xmlEditor.comments.emptyResolved"}{/if}</p></div>
					{/if}

					{foreach from=$shownComments item=comment}
						<article id="comment-{$comment.id|escape}" class="xmlEditor-comment{if !$comment.isOpen} xmlEditor-comment--closed{/if}" aria-labelledby="comment-heading-{$comment.id|escape}">
							<header class="xmlEditor-comment__head">
								<span class="xmlEditor-chip xmlEditor-chip--{$comment.status|escape}">{translate key="plugins.generic.xmlEditor.comments.status."|cat:$comment.status|escape}</span>
								<h2 id="comment-heading-{$comment.id|escape}" class="xmlEditor-comment__number">{translate key="plugins.generic.xmlEditor.comments.position" number=$comment.number|escape total=$total|escape}</h2>
							</header>
							<div class="xmlEditor-comment__body">
								{if $comment.quotedText != ''}
									<figure class="xmlEditor-passage">
										<figcaption class="xmlEditor-passage__label">{translate key="plugins.generic.xmlEditor.comments.passage"}</figcaption>
										<blockquote class="xmlEditor-passage__text">{$comment.quotedText|escape}</blockquote>
									</figure>
								{/if}
								<div class="xmlEditor-post">
									<span class="xmlEditor-avatar" aria-hidden="true">{$comment.authorInitials|escape}</span>
									<div class="xmlEditor-post__main">
										<p class="xmlEditor-post__meta"><strong>{$comment.authorName|escape}</strong> <span class="xmlEditor-muted">&middot; {translate key="plugins.generic.xmlEditor.comments.authorRole"} &middot; {if $comment.createdAtTs}{$comment.createdAtTs|date_format:$datetimeFormatShort|escape}{else}{$comment.createdAt|escape}{/if}</span></p>
										<p class="xmlEditor-comment__text">{$comment.content|escape}</p>
									</div>
								</div>

								{if $comment.replies}
									<h3 class="xmlEditor-visually-hidden">{translate key="plugins.generic.xmlEditor.comments.replies"}</h3>
									<ol class="xmlEditor-replies">
										{foreach from=$comment.replies item=reply}
											<li class="xmlEditor-post xmlEditor-post--reply">
												<span class="xmlEditor-avatar xmlEditor-avatar--reply" aria-hidden="true">{$reply.authorInitials|escape}</span>
												<div class="xmlEditor-post__main">
													<p class="xmlEditor-post__meta"><strong>{$reply.authorName|escape}</strong> <span class="xmlEditor-muted">&middot; {if $reply.createdAtTs}{$reply.createdAtTs|date_format:$datetimeFormatShort|escape}{else}{$reply.createdAt|escape}{/if}</span>{if $reply.viaOjs} <span class="xmlEditor-badge xmlEditor-badge--small">{translate key="plugins.generic.xmlEditor.comments.viaOjs"}</span>{/if}</p>
													<p class="xmlEditor-comment__text">{$reply.content|escape}</p>
												</div>
											</li>
										{/foreach}
									</ol>
								{/if}

								{if $comment.resolved}
									<p class="xmlEditor-resolved"><span aria-hidden="true">&#10003;</span>
										{if $comment.resolved.atTs}{assign var="resolvedDate" value=$comment.resolved.atTs|date_format:$dateFormatShort}{else}{assign var="resolvedDate" value=$comment.resolved.at}{/if}
										{if $comment.status == 'resolved'}{assign var="closedWord" value="resolved"}{else}{assign var="closedWord" value="closed"}{/if}
										{if $comment.resolved.byName != ''}
											{translate key="plugins.generic.xmlEditor.comments."|cat:$closedWord|cat:"By" name=$comment.resolved.byName|escape date=$resolvedDate|escape}
										{else}
											{translate key="plugins.generic.xmlEditor.comments."|cat:$closedWord|cat:"On" date=$resolvedDate|escape}
										{/if}
										{if $comment.resolved.viaOjs}<span class="xmlEditor-badge xmlEditor-badge--small">{translate key="plugins.generic.xmlEditor.comments.viaOjs"}</span>{/if}
									</p>
									{if $comment.resolved.note != ''}
										<p class="xmlEditor-resolved__note">{translate key="plugins.generic.xmlEditor.comments.resolvedNote"}: <span class="xmlEditor-comment__text">{$comment.resolved.note|escape}</span></p>
									{/if}
								{/if}
							</div>

							<footer class="xmlEditor-actions">
								{if $comment.isOpen}
									<details class="xmlEditor-action"{if $keep.commentId == $comment.id && ($keepAction == 'reply' || $keep.content != '')} open{/if}>
										<summary class="xmlEditor-button xmlEditor-button--primary">{translate key="plugins.generic.xmlEditor.comments.replyOpen"}</summary>
										<form class="xmlEditor-form" method="post" action="{url page="xmlEditor" op="commentAction" path=$submissionId|escape}">
											{csrf}
											<input type="hidden" name="commentAction" value="reply" />
											<input type="hidden" name="commentId" value="{$comment.id|escape}" />
											<label for="reply-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.replyLabel"}</label>
											<textarea id="reply-{$comment.id|escape}" name="content" rows="4" maxlength="5000" required placeholder="{translate key="plugins.generic.xmlEditor.comments.replyHint"}">{if $keep.commentId == $comment.id}{$keep.content|escape}{/if}</textarea>
											<div class="xmlEditor-form__buttons">
												<button type="submit" class="xmlEditor-button xmlEditor-button--primary">{translate key="plugins.generic.xmlEditor.comments.reply"}</button>
												<button type="button" class="xmlEditor-button xmlEditor-button--link xmlEditor-cancel">{translate key="plugins.generic.xmlEditor.comments.cancel"}</button>
											</div>
										</form>
									</details>
									<details class="xmlEditor-action"{if $keep.commentId == $comment.id && ($keepAction == 'resolve' || $keep.note != '')} open{/if}>
										<summary class="xmlEditor-button xmlEditor-button--resolve">{translate key="plugins.generic.xmlEditor.comments.resolve"}</summary>
										<form class="xmlEditor-form" method="post" action="{url page="xmlEditor" op="commentAction" path=$submissionId|escape}">
											{csrf}
											<input type="hidden" name="commentAction" value="resolve" />
											<input type="hidden" name="commentId" value="{$comment.id|escape}" />
											<label for="note-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.comments.noteLabel"} <span class="xmlEditor-muted xmlEditor-normal">{translate key="plugins.generic.xmlEditor.comments.optional"}</span></label>
											<textarea id="note-{$comment.id|escape}" name="note" rows="3" maxlength="2000">{if $keep.commentId == $comment.id}{$keep.note|escape}{/if}</textarea>
											<div class="xmlEditor-form__buttons">
												<button type="submit" class="xmlEditor-button xmlEditor-button--success">{translate key="plugins.generic.xmlEditor.comments.resolve"}</button>
												<button type="button" class="xmlEditor-button xmlEditor-button--link xmlEditor-cancel">{translate key="plugins.generic.xmlEditor.comments.cancel"}</button>
											</div>
										</form>
									</details>
								{else}
									<form method="post" action="{url page="xmlEditor" op="commentAction" path=$submissionId|escape}">
										{csrf}
										<input type="hidden" name="commentAction" value="reopen" />
										<input type="hidden" name="commentId" value="{$comment.id|escape}" />
										<button type="submit" class="xmlEditor-button xmlEditor-button--secondary">{translate key="plugins.generic.xmlEditor.comments.reopen"}</button>
									</form>
								{/if}
							</footer>
						</article>
					{/foreach}
				{/if}
			</div>

			<aside class="xmlEditor-side">
				{if !$unavailable && $comments}
					<section class="xmlEditor-box" aria-labelledby="xmlEditor-progress-heading">
						<h2 id="xmlEditor-progress-heading" class="xmlEditor-box__heading">{translate key="plugins.generic.xmlEditor.comments.progress"}</h2>
						<p class="xmlEditor-muted">
							{translate key="plugins.generic.xmlEditor.comments.progressCount" resolved=$closedTotal|escape total=$total|escape}
							&middot;
							{if $openTotal}{translate key="plugins.generic.xmlEditor.comments.progressOpen" open=$openTotal|escape}{else}{translate key="plugins.generic.xmlEditor.comments.progressDone"}{/if}
						</p>
						<div class="xmlEditor-progress" role="progressbar" aria-label="{translate key="plugins.generic.xmlEditor.comments.progressLabel"}" aria-valuemin="0" aria-valuemax="{$total|escape}" aria-valuenow="{$closedTotal|escape}">
							<div class="xmlEditor-progress__bar" style="width: {$percentResolved|escape}%"></div>
						</div>
					</section>
				{/if}
				<section class="xmlEditor-box" aria-labelledby="xmlEditor-how-heading">
					<h2 id="xmlEditor-how-heading" class="xmlEditor-box__heading">{translate key="plugins.generic.xmlEditor.comments.howTitle"}</h2>
					<p class="xmlEditor-muted">{translate key="plugins.generic.xmlEditor.comments.howText1"}</p>
					<p class="xmlEditor-muted">{translate key="plugins.generic.xmlEditor.comments.howText2"}</p>
				</section>
			</aside>
		</div>
	</div>
{/block}

{**
 * templates/pubreadyComments.tpl
 *
 * The pubReady comments shared with the authors of one submission.
 * Every value from pubReady is plain text and escaped here. The page body is
 * inside backend.tpl's Vue app, so the content is marked v-pre: a "{{ }}" in a
 * comment must stay text, never become a Vue expression.
 * Server-rendered: the tabs are links, each form opens in a <details>, so the
 * page works without JavaScript. The only links are the OJS-built addresses.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="xmlEditor__pubreadyComments" v-pre>

	<a class="xpc__back" href="{$backUrl|escape}"><span aria-hidden="true">&larr;</span> {translate key="plugins.generic.xmlEditor.pubreadyComments.backTo" id=$submissionId|escape}</a>
	<div class="xpc__titleRow">
		<h1 class="app__pageHeading">{translate key="plugins.generic.xmlEditor.pubreadyComments.heading"}</h1>
		<span class="xpc__source">{translate key="plugins.generic.xmlEditor.pubreadyComments.fromPubready"}</span>
	</div>
	{if $submissionTitle}
		<p class="xpc__subtitle">{$submissionTitle|escape}</p>
	{/if}

	{if $doneKey}
		<div class="xpc__notice xpc__notice--ok" role="status"><span class="xpc__tick" aria-hidden="true">&#10003;</span> {translate key=$doneKey}</div>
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
		<p class="xpc__empty">{translate key="plugins.generic.xmlEditor.pubreadyComments.none"}</p>
	{else}
		{assign var=showOpen value=($show !== 'resolved')}
		<div class="xpc__layout">
			<div class="xpc__main">
				<nav class="xpc__tabs" aria-label="{translate key="plugins.generic.xmlEditor.pubreadyComments.filter"}">
					<a href="{$openTabUrl|escape}" class="xpc__tab{if $showOpen} xpc__tab--current{/if}"{if $showOpen} aria-current="page"{/if}>{translate key="plugins.generic.xmlEditor.pubreadyComments.status.open"} <span class="xpc__tabCount">{$openTotal|escape}</span></a>
					<a href="{$resolvedTabUrl|escape}" class="xpc__tab{if !$showOpen} xpc__tab--current{/if}"{if !$showOpen} aria-current="page"{/if}>{translate key="plugins.generic.xmlEditor.pubreadyComments.status.resolved"} <span class="xpc__tabCount">{$resolvedTotal|escape}</span></a>
				</nav>

				{if $showOpen && !$openTotal}
					<p class="xpc__empty">{translate key="plugins.generic.xmlEditor.pubreadyComments.empty.open"}</p>
				{elseif !$showOpen && !$resolvedTotal}
					<p class="xpc__empty">{translate key="plugins.generic.xmlEditor.pubreadyComments.empty.resolved"}</p>
				{/if}

				{foreach from=$comments item=comment}
					{if $comment.isOpen === $showOpen}
					{assign var=keptHere value=($keptCommentId === $comment.id)}
					<article id="xpc-comment-{$comment.id|escape}" class="xpc__comment" aria-labelledby="xpc-{$comment.id|escape}">
						<h2 id="xpc-{$comment.id|escape}" class="xpc__head">
							{if $comment.isOpen}
								<span class="xpc__status xpc__status--open">{translate key="plugins.generic.xmlEditor.pubreadyComments.status.open"}</span>
							{elseif $comment.status === 'wont_fix'}
								<span class="xpc__status xpc__status--wontFix">{translate key="plugins.generic.xmlEditor.pubreadyComments.status.wontFix"}</span>
							{else}
								<span class="xpc__status xpc__status--resolved">{translate key="plugins.generic.xmlEditor.pubreadyComments.status.resolved"}</span>
							{/if}
							<span class="xpc__number">{translate key="plugins.generic.xmlEditor.pubreadyComments.number" number=$comment.number|escape total=$total|escape}</span>
						</h2>

						<div class="xpc__body">
							{if $comment.quotedText}
								<blockquote class="xpc__quote">
									<span class="xpc__quoteLabel">{translate key="plugins.generic.xmlEditor.pubreadyComments.quoted"}</span>
									<q>{$comment.quotedText|escape}</q>
								</blockquote>
							{/if}

							<div class="xpc__entry">
								<span class="xpc__avatar" aria-hidden="true">{$comment.initials|escape}</span>
								<div class="xpc__entryText">
									<p class="xpc__byline"><strong>{$comment.authorName|escape}</strong> <span class="xpc__meta">&middot; {translate key="plugins.generic.xmlEditor.pubreadyComments.role"}{if $comment.createdAtLabel} &middot; {$comment.createdAtLabel|escape}{/if}</span></p>
									<p class="xpc__text">{$comment.content|escape}</p>
								</div>
							</div>

							{if $comment.replies}
								<ul class="xpc__replies" aria-label="{translate key="plugins.generic.xmlEditor.pubreadyComments.replies"}">
									{foreach from=$comment.replies item=reply}
										<li class="xpc__entry xpc__entry--reply">
											<span class="xpc__avatar xpc__avatar--reply" aria-hidden="true">{$reply.initials|escape}</span>
											<div class="xpc__entryText">
												<p class="xpc__byline"><strong>{$reply.authorName|escape}</strong>{if $reply.createdAtLabel} <span class="xpc__meta">&middot; {$reply.createdAtLabel|escape}</span>{/if}{if $reply.viaOjs} <span class="xpc__via">{translate key="plugins.generic.xmlEditor.pubreadyComments.viaOjs"}</span>{/if}</p>
												<p class="xpc__text">{$reply.content|escape}</p>
											</div>
										</li>
									{/foreach}
								</ul>
							{/if}

							{if $comment.resolved}
								<p class="xpc__resolved"><span aria-hidden="true">&#10003;</span> {translate key="plugins.generic.xmlEditor.pubreadyComments.closedBy"}{if $comment.resolved.byName} {$comment.resolved.byName|escape}{/if}{if $comment.resolved.atLabel}, {$comment.resolved.atLabel|escape}{/if}{if $comment.resolved.viaOjs} <span class="xpc__via">{translate key="plugins.generic.xmlEditor.pubreadyComments.viaOjs"}</span>{/if}</p>
								{if $comment.resolved.note}<p class="xpc__text xpc__resolvedNote">{$comment.resolved.note|escape}</p>{/if}
							{/if}
						</div>

						<div class="xpc__actions">
							{if $comment.isOpen}
								<details class="xpc__action" name="xpc-action-{$comment.id|escape}"{if $keptHere && $keptAction === 'reply'} open{/if}>
									<summary class="xpc__button xpc__button--primary">{translate key="plugins.generic.xmlEditor.pubreadyComments.replyOpen"}</summary>
									<form method="post" action="{$actionUrl|escape}">
										{csrf}
										<input type="hidden" name="action" value="reply">
										<input type="hidden" name="commentId" value="{$comment.id|escape}">
										<label for="xpc-reply-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.pubreadyComments.reply"}</label>
										<textarea id="xpc-reply-{$comment.id|escape}" name="content" rows="3" placeholder="{translate key="plugins.generic.xmlEditor.pubreadyComments.replyPlaceholder"}" maxlength="{$maxContent|escape}" required>{if $keptAction === 'reply' && $keptCommentId === $comment.id}{$keptText|escape:"htmlall":"UTF-8"}{/if}</textarea>
										<button type="submit" class="xpc__button xpc__button--primary">{translate key="plugins.generic.xmlEditor.pubreadyComments.sendReply"}</button>
									</form>
								</details>
								<details class="xpc__action" name="xpc-action-{$comment.id|escape}"{if $keptHere && $keptAction === 'resolve'} open{/if}>
									<summary class="xpc__button xpc__button--resolve">{translate key="plugins.generic.xmlEditor.pubreadyComments.resolve"}</summary>
									<form method="post" action="{$actionUrl|escape}">
										{csrf}
										<input type="hidden" name="action" value="resolve">
										<input type="hidden" name="commentId" value="{$comment.id|escape}">
										<label for="xpc-note-{$comment.id|escape}">{translate key="plugins.generic.xmlEditor.pubreadyComments.note"}</label>
										<textarea id="xpc-note-{$comment.id|escape}" name="note" rows="2" maxlength="{$maxNote|escape}">{if $keptAction === 'resolve' && $keptCommentId === $comment.id}{$keptText|escape:"htmlall":"UTF-8"}{/if}</textarea>
										<button type="submit" class="xpc__button xpc__button--done">{translate key="plugins.generic.xmlEditor.pubreadyComments.resolve"}</button>
									</form>
								</details>
							{else}
								<form method="post" action="{$actionUrl|escape}">
									{csrf}
									<input type="hidden" name="action" value="reopen">
									<input type="hidden" name="commentId" value="{$comment.id|escape}">
									<button type="submit" class="xpc__button xpc__button--secondary">{translate key="plugins.generic.xmlEditor.pubreadyComments.reopen"}</button>
								</form>
							{/if}
						</div>
					</article>
					{/if}
				{/foreach}
			</div>

			<aside class="xpc__sidebar">
				<section class="xpc__panel" aria-labelledby="xpc-progress">
					<h2 id="xpc-progress" class="xpc__panelTitle">{translate key="plugins.generic.xmlEditor.pubreadyComments.progress.title"}</h2>
					<p class="xpc__panelText">
						{translate key="plugins.generic.xmlEditor.pubreadyComments.progress" resolved=$resolvedTotal|escape total=$total|escape}
						&middot;
						{if $openTotal}
							{translate key="plugins.generic.xmlEditor.pubreadyComments.progress.open" waiting=$openTotal|escape}
						{else}
							{translate key="plugins.generic.xmlEditor.pubreadyComments.progress.done"}
						{/if}
					</p>
					<div class="xpc__progress" role="progressbar" aria-label="{translate key="plugins.generic.xmlEditor.pubreadyComments.progress.label"}" aria-valuemin="0" aria-valuemax="{$total|escape}" aria-valuenow="{$resolvedTotal|escape}">
						<div class="xpc__progressBar" style="width: {$progressPct|escape}%"></div>
					</div>
				</section>
				<section class="xpc__panel" aria-labelledby="xpc-help">
					<h2 id="xpc-help" class="xpc__panelTitle">{translate key="plugins.generic.xmlEditor.pubreadyComments.help.title"}</h2>
					<p class="xpc__panelText">{translate key="plugins.generic.xmlEditor.pubreadyComments.help.ask"}</p>
					<p class="xpc__panelText">{translate key="plugins.generic.xmlEditor.pubreadyComments.help.resolve"}</p>
				</section>
			</aside>
		</div>
	{/if}
</div>
{/block}

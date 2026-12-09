{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div id="contact-listens" class="generic-page-wrapper">
	<h2>{{$title}}</h2>

	{{if !$tracks}}
		<p>{{$no_tracks}}</p>
	{{else}}
		<table class="table">
			<thead>
				<tr>
					<th></th>
					<th>{{$artist}}</th>
					<th>{{$track}}</th>
					<th>{{$album}}</th>
					<th>{{$played}}</th>
					<th></th>
				</tr>
			</thead>
			<tbody>
				{{foreach $tracks as $listen name=tracks}}
				<tr>
					<td>{{if $listen.cover}}<img src="{{$listen.cover}}" alt="" aria-hidden="true" width="40" height="40" style="max-width: none; object-fit: cover" loading="lazy">{{/if}}</td>
					<td>{{$listen.artist}}</td>
					<td>{{if $listen.url}}<a href="{{$listen.url}}" target="_blank" rel="noopener noreferrer">{{$listen.title}}</a>{{else}}{{$listen.title}}{{/if}}</td>
					<td>{{$listen.album}}</td>
					<td><time datetime="{{$listen.utc}}" title="{{$listen.date}}">{{$listen.ago}}</time></td>
					<td>
						{{if $listen.services}}
						<ul class="nav nav-pills">
							<li class="dropdown pull-right">
								<button type="button" class="btn btn-link dropdown-toggle" id="listen-menu-button-{{$smarty.foreach.tracks.index}}" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="{{$play}}" aria-label="{{$play}}">
									<i class="ri ri-play-circle-line" aria-hidden="true"></i>
								</button>
								<ul class="dropdown-menu pull-right" role="menu" aria-labelledby="listen-menu-button-{{$smarty.foreach.tracks.index}}">
									{{if $listen.player}}
									<li><button role="menuitem" type="button" class="btn-link" onclick="var row = document.getElementById('listen-player-{{$smarty.foreach.tracks.index}}'); row.hidden = !row.hidden;">{{$player}}</button></li>
									<li class="divider"></li>
									{{/if}}
									{{foreach $listen.services as $service}}
									<li><a role="menuitem" href="{{$service.url}}" target="_blank" rel="noopener noreferrer">{{$service.name}}</a></li>
									{{/foreach}}
								</ul>
							</li>
						</ul>
						{{/if}}
					</td>
				</tr>
				{{if $listen.player}}
				<tr id="listen-player-{{$smarty.foreach.tracks.index}}" hidden>
					<td colspan="6" style="border-top: none">
						<iframe src="{{$listen.player}}" width="100%" height="150" loading="lazy" frameborder="0" allowtransparency allowfullscreen sandbox="allow-same-origin allow-scripts allow-presentation allow-popups allow-popups-to-escape-sandbox"></iframe>
					</td>
				</tr>
				{{/if}}
				{{/foreach}}
			</tbody>
		</table>
	{{/if}}

	{{$paginate nofilter}}
</div>

{{*
  * Copyright (C) 2010-2026, the Friendica project
  * SPDX-FileCopyrightText: 2010-2026 the Friendica project
  *
  * SPDX-License-Identifier: AGPL-3.0-or-later
  *}}
<div class="generic-page-wrapper">
	<h1>{{$title}}</h1>
	<p>{{$description}}</p>
	<p>{{$public}}</p>
	<form action="settings/scrobbling" method="post" autocomplete="off">
		<input type="hidden" name="form_security_token" value="{{$form_security_token}}">
		<div class="form-group">
			<label for="scrobbling-url">{{$url_label}}</label>
			<input type="text" id="scrobbling-url" class="form-control" value="{{$url}}" readonly>
		</div>
		{{if $token}}
		<div class="form-group">
			<label for="scrobbling-token">{{$token_label}}</label>
			<input type="text" id="scrobbling-token" class="form-control" value="{{$token}}" readonly>
		</div>
		<p>{{$generate_hint}}</p>
		{{else}}
		<p>{{$no_token}}</p>
		{{/if}}
		<p>
			<button type="submit" name="generate" value="1" class="btn btn-primary">{{$generate}}</button>
			{{if $token}}
			<button type="submit" name="remove" value="1" class="btn btn-default">{{$remove}}</button>
			{{/if}}
		</p>
	</form>
</div>

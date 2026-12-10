@if ($challenge)
{{ '@'.$sender }} challenged you to a guitar battle on GUIT4R.
@if ($activated)
This challenge also activates your membership. Sign in to review it and decide whether to accept.
@elseif (! ($existingMember ?? false))
Create your account with this email address to view the challenge and decide whether to accept it.
@endif
@else
{{ '@'.$sender }} invited you to join GUIT4R.
@if ($activated)
Your membership is active. Sign in to challenge guitarists and vote on battles.
@else
Use this email address when you create your account.
@endif
@endif

{{ ($existingMember ?? false) ? 'Review the challenge' : ($activated ? 'View your profile' : 'Open invitation') }}
{{ $link }}

@if ($challenge)
{{ '@'.$sender }} challenged you to a guitar battle on GUIT4R.
Create your account with this email address to view the challenge and decide whether to accept it.
@else
{{ '@'.$sender }} invited you to join GUIT4R.
Use this email address when you create your account.
@endif

Open invitation
{{ $link }}

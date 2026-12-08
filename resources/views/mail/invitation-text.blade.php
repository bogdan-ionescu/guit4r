@if ($challenge)
{{ '@'.$sender }} challenged you to a guitar battle on GUIT4R.
@unless ($existingMember ?? false)
Create your account with this email address to view the challenge and decide whether to accept it.
@endunless
@else
{{ '@'.$sender }} invited you to join GUIT4R.
Use this email address when you create your account.
@endif

{{ ($existingMember ?? false) ? 'Review the challenge' : 'Open invitation' }}
{{ $link }}

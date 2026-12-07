@if ($challenge)
    <p>{{ '@'.$sender }} challenged you to a guitar battle on GUIT4R.</p>
    <p>Join with this email address to view the challenge and decide whether to accept it.</p>
@else
    <p>{{ '@'.$sender }} invited you to join GUIT4R.</p>
    <p>Use this email address when you create your account.</p>
@endif
<p><a href="{{ $link }}">Open invitation</a></p>

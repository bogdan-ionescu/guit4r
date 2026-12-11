@props(['challenger', 'opponent'])

@foreach (['left' => $challenger, 'right' => $opponent] as $side => $player)
    @if ($backdrop = $player->avatarUrl())
        <img class="battle-backdrop battle-backdrop-{{ $side }}" src="{{ $backdrop }}" alt="">
    @endif
@endforeach

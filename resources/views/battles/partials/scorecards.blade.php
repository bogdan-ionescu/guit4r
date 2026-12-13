<section class="panel scorecards" aria-labelledby="scorecards-title">
    <h2 id="scorecards-title">Voter scorecards</h2>

    @if ($scorecards->isEmpty())
        <p class="empty">No ballots were cast for this battle.</p>
    @else
        @php
            $groups = [...$skills, 'total'];
            $shortLabels = [
                'precision' => 'Prec.',
                'rhythm' => 'Rhy.',
                'phrasing' => 'Phr.',
                'creativity' => 'Creat.',
                'originality' => 'Orig.',
                'response' => 'Resp.',
            ];
            $players = array_keys($names);
        @endphp

        <table class="scorecard-table" aria-labelledby="scorecards-title">
            <colgroup class="scorecard-voter-column" span="1"></colgroup>
            @foreach ($names as $handle)
                <colgroup span="{{ count($groups) }}"></colgroup>
            @endforeach
            <thead>
                <tr>
                    <th scope="col" rowspan="2" class="scorecard-voter">Voter</th>
                    @foreach ($names as $handle)
                        <th scope="colgroup" colspan="{{ count($groups) }}" class="scorecard-player"><x-guitarist-handle :username="$handle" /></th>
                    @endforeach
                </tr>
                <tr>
                    @foreach ($names as $handle)
                        @foreach ($groups as $group)
                            <th scope="col" aria-label="{{ ucfirst($group) }}">
                                <span class="scorecard-label-full">{{ ucfirst($group) }}</span>
                                <span class="scorecard-label-short" aria-hidden="true">{{ $shortLabels[$group] ?? ucfirst($group) }}</span>
                            </th>
                        @endforeach
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($scorecards as $card)
                    <tr>
                        <th scope="row" class="scorecard-voter"><x-guitarist-handle :username="$card['voter']['username']" /></th>
                        @foreach ($players as $id)
                            @foreach ($skills as $skill)
                                <td>{{ $card['skills'][$skill][$id] ?? '—' }}</td>
                            @endforeach
                            <td class="scorecard-total">{{ $card['totals'][$id] }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>

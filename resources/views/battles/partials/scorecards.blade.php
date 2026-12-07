<section class="panel scorecards" aria-labelledby="scorecards-title">
    <h2 id="scorecards-title">Voter scorecards</h2>

    <div class="scorecard-list">
        @forelse ($data['scorecards'] as $card)
            <article class="scorecard">
                <h3 id="scorecard-voter-{{ $loop->iteration }}">{{ '@'.$card['voter']['username'] }}</h3>
                <table aria-labelledby="scorecard-voter-{{ $loop->iteration }}">
                    <thead>
                        <tr>
                            <th scope="col">Category</th>
                            @foreach ($names as $handle)
                                <th scope="col">{{ $handle }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($skills as $skill)
                            <tr>
                                <th scope="row">{{ ucfirst($skill) }}</th>
                                @foreach ($names as $id => $handle)
                                    <td>{{ $card['skills'][$skill][$id] }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th scope="row">Subtotal</th>
                            @foreach ($names as $id => $handle)
                                <td>{{ $card['totals'][$id] }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </article>
        @empty
            <p class="empty">No ballots were cast for this battle.</p>
        @endforelse
    </div>
</section>

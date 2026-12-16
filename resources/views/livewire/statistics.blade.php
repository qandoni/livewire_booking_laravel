<?php
use App\Models\Booking;
use App\Models\Room;
use App\Models\Addon;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;

new #[Layout('layouts.app')] class extends Component {
    public function with(): array
    {
        abort_unless(auth()->user()->hasRole('admin'),403);
        Booking::expirePending();
        $paid = Booking::where('status','active')->where('payment_status','paid')->with('addons')->get();
        $revenue = $paid->sum('total_price');
        $rooms = Room::all()->map(fn($room)=>[
            $room->name, $paid->where('room_id',$room->id)->count(),
            $paid->where('room_id',$room->id)->sum('total_price')
        ])->sortByDesc(1);
        $items = $paid->flatMap(fn($b)=>$b->addons);
        $services = Addon::all()->map(fn($a)=>[
            $a->name, $items->where('id',$a->id)->sum('pivot.quantity'),
            $items->where('id',$a->id)->sum(fn($i)=>$i->pivot->quantity*$i->pivot->price_at_booking)
        ])->sortByDesc(1);
        return compact('paid','revenue','rooms','services') + [
            'cancelled'=>Booking::where('status','cancelled')->count(),
            'expired'=>Booking::where('status','expired')->count(),
        ];
    }
}; ?>
<section class="club">
    <h1>Статистика</h1>
    <div class="hero">
        <small>ЗА ВСЁ ВРЕМЯ · ОПЛАЧЕНО БЕЗ ОТМЕН</small>
        <h1>{{ number_format($revenue,2,',',' ') }} ₽</h1>
        Броней {{ $paid->count() }} · Средний чек {{ round($revenue/max(1,$paid->count()),2) }} ₽
    </div>
    Отменено {{ $cancelled }} · Срок оплаты истёк у {{ $expired }}
    <div class="cards">
        @foreach(['Залы с учётом услуг'=>$rooms,'Услуги отдельно'=>$services] as $title=>$rows)
            <article class="pad">
                <h2>{{ $title }}</h2>
                @foreach($rows as [$name,$count,$amount])
                    <div class="line"><b>{{ $name }}</b> {{ $count }} шт. · {{ $amount }} ₽</div>
                    <progress style="width:100%;accent-color:#146655" value="{{ $count }}" max="{{ max(1,$rows->max(1)) }}"></progress>
                @endforeach
            </article>
        @endforeach
    </div>
</section>

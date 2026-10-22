{{-- 「10時間30分」の表示。数字を大きく、単位を小さくして狭い幅でも収める（JSの durationHtml と同じ形） --}}
<span class="tabular-nums whitespace-nowrap">{{ intdiv((int) $minutes, 60) }}<span class="text-[0.6em] font-medium mx-0.5">時間</span>{{ str_pad((string) ((int) $minutes % 60), 2, '0', STR_PAD_LEFT) }}<span class="text-[0.6em] font-medium ml-0.5">分</span></span>

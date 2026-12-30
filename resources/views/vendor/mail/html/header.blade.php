@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
<span style="font-size: 20px; font-weight: 700; color: #1266e4; letter-spacing: -0.01em;">{{ trim($slot) !== '' ? trim($slot) : 'Ruang Studi' }}</span>
</a>
</td>
</tr>

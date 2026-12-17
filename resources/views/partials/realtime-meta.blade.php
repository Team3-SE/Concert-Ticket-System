{{--
 * realtime-meta.blade.php
 * ใส่ key สำหรับเชื่อม Real-time (Reverb) ใน <head> ถ้าไม่ได้เปิดใช้ (BROADCAST_CONNECTION != reverb) หน้าเว็บจะดึงข้อมูลซ้ำเป็นช่วง ๆ แทน
 * @Author 67160292 ธีรเมธ พลสาย
 * @Create Date 01/12/2569
--}}
@if(config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key'))
  <meta name="realtime-key" content="{{ config('broadcasting.connections.reverb.key') }}">
@endif

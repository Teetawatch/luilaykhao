{{-- ข้อผิดพลาดจาก server เป็น JSON ให้ intake.smart-form วางใต้ช่องของมันและเลื่อนไปช่องแรก
     (กล่องสรุปด้านบนยังอยู่ — ใช้ได้แม้ JavaScript ไม่ทำงาน) --}}
@if ($errors->any())
    <script type="application/json" id="intake-errors">@json($errors->getMessages())</script>
@endif

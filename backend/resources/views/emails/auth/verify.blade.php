@extends('emails.auth.layout')
@section('intro', 'Cảm ơn bạn đã đăng ký KnowledgeHub. Hãy xác thực email để kích hoạt tài khoản.')
@section('button', 'Xác thực email')
@section('notes')
<p style="font-size:12px;color:#4A5162;margin:0 0 10px;">Liên kết có hiệu lực trong 60 phút. Nếu nút không hoạt động, hãy sao chép địa chỉ này vào trình duyệt: <span style="overflow-wrap:anywhere;">{{ $url }}</span></p>
<p style="font-size:12px;color:#4A5162;margin:0 0 10px;">Nếu bạn không tạo tài khoản, hãy bỏ qua thư này.</p>
@endsection

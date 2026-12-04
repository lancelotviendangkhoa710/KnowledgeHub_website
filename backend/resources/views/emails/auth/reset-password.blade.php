@extends('emails.auth.layout')
@section('intro', 'Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản này.')
@section('button', 'Đặt lại mật khẩu')
@section('notes')
<p style="font-size:12px;color:#4A5162;margin:0 0 10px;">Liên kết có hiệu lực trong 60 phút và chỉ dùng được một lần. Nếu nút không hoạt động, hãy sao chép địa chỉ này vào trình duyệt: <span style="overflow-wrap:anywhere;">{{ $url }}</span></p>
<p style="font-size:12px;color:#4A5162;margin:0 0 10px;">Nếu bạn không yêu cầu, hãy bỏ qua thư này. Mật khẩu của bạn sẽ không thay đổi.</p>
@endsection

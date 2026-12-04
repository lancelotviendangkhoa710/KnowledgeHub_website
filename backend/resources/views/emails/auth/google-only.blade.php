@extends('emails.auth.layout')
@section('intro', 'Có yêu cầu đặt lại mật khẩu cho email này. Tài khoản của bạn được tạo bằng Google nên không có mật khẩu riêng. Hãy dùng nút Đăng nhập bằng Google ở trang đăng nhập.')
@section('button', 'Đến trang đăng nhập')
@section('notes')
<p style="font-size:12px;color:#4A5162;margin:0 0 10px;">Nếu bạn không gửi yêu cầu này, hãy bỏ qua thư. Tài khoản của bạn vẫn an toàn.</p>
@endsection

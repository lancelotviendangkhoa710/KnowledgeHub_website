{{-- Fixed light colours and inline styles: Gmail and Outlook do not read CSS variables. --}}
<!DOCTYPE html>
<html lang="vi">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px 16px;background:#F3F5FA;">
<div style="max-width:480px;margin:0 auto;background:#FFFFFF;border:1px solid #DCE1EC;border-radius:10px;padding:28px 24px;font-family:Arial,Helvetica,sans-serif;color:#101214;font-size:14px;line-height:1.6;">
<div style="font-weight:800;font-size:18px;color:#2443E0;margin-bottom:20px;">KnowledgeHub</div>
<p style="margin:0 0 14px;">Chào {{ $name }},</p>
<p style="margin:0 0 14px;">@yield('intro')</p>
<a href="{{ $url }}" style="display:inline-block;background:#2443E0;color:#FFFFFF;font-weight:700;font-size:14px;padding:12px 22px;border-radius:999px;text-decoration:none;margin:6px 0 18px;">@yield('button')</a>
@yield('notes')
<div style="border-top:1px solid #DCE1EC;margin-top:18px;padding-top:14px;font-size:12px;color:#737B8E;">KnowledgeHub, nền tảng học tập có chọn lọc.</div>
</div>
</body>
</html>

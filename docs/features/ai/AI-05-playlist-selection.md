# AI-05: Chọn playlist và video trước khi tạo khóa học

Luồng: nhập chủ đề → tìm tối đa 5 playlist công khai → chọn playlist → giữ/bỏ video → tạo và đăng.
Giới hạn 2–20 video mỗi khóa học; giữ thứ tự playlist gốc. Playlist dài hơn giới hạn vẫn xuất hiện.
Video riêng tư, không cho nhúng hoặc đang livestream không thể chọn. Trước khi gọi model, AI service lấy lại metadata và kiểm tra mọi ID đã chọn thuộc playlist và vẫn khả dụng.

## API bổ sung

`POST /api/ai/agents/courses/playlists`, body `{topic}`: cùng quyền tạo khóa học (contributor/admin active), cùng feature flag, throttle 6/phút. Trả envelope `data.playlists`: mỗi playlist có `source_playlist_id`, `source_playlist_title`, `total_videos`, `truncated`, `videos` (video_id, title, description, available). Không tạo bài viết hoặc gọi model.

`POST /api/ai/agents/courses` nhận thêm `playlist_id` và `video_ids` (cả hai cùng có hoặc cùng vắng để tương thích client cũ). Video ID duy nhất, 2–20 video, không vượt `max_videos`. Frontend gửi thứ tự gốc; backend kiểm tra nguồn và thứ tự kết quả AI trước khi xuất bản. Internal endpoint tương ứng: `/v1/agents/course/playlists`, có service token và feature flag.

Để giới hạn thời gian gọi YouTube, preview đọc tối đa 500 video mỗi playlist và thông báo rõ nếu còn video chưa hiển thị. Khóa học vẫn giới hạn 20 video.

## Kiểm chứng

AI tests kiểm tra phân trang, nguồn dài 32 video, trạng thái nhúng, ID lạ, video không còn khả dụng, giới hạn và thứ tự. Backend tests kiểm tra guest/user bị chặn, contributor/admin được tìm, không xuất bản lúc tìm, validation và truyền lựa chọn. Browser smoke dùng API giả lập để kiểm tra chọn/bỏ và payload. Runtime CI chạy toàn bộ backend/AI tests và build frontend trước deploy.

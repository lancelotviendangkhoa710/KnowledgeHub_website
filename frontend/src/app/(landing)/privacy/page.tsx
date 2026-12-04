import type { Metadata } from 'next';
import s from './privacy.module.css';

export const metadata: Metadata = { title: 'Chính sách quyền riêng tư' };

const CONTACT_EMAIL = 'knowledgehub.uit.vn@gmail.com';

export default function PrivacyPage() {
  return (
    <div className={`kh-wrap ${s.page}`}>
      <h1>Chính sách quyền riêng tư</h1>
      <p className={s.updated}>Cập nhật ngày 05/12/2026</p>
      <p className={s.note}>KnowledgeHub là đồ án học phần, không phải sản phẩm thương mại. Trang này cho biết chúng tôi thu thập dữ liệu nào, dùng vào việc gì và bạn có những quyền gì với dữ liệu đó.</p>
      <article className={s.text}>
        <h2>Dữ liệu thu thập</h2>
        <ul>
          <li>Thông tin tài khoản: tên, email, vai trò và trạng thái tài khoản. Mật khẩu chỉ được lưu ở dạng đã băm.</li>
          <li>Dữ liệu học tập: khóa học đã lưu, tiến độ và lộ trình của bạn.</li>
          <li>Trợ lý AI: nội dung trò chuyện, những ghi nhớ bạn yêu cầu lưu, tài liệu bạn tải lên Notebook và phần chữ trích từ tài liệu đó.</li>
          <li>Nội dung bạn soạn nếu bạn là người đóng góp.</li>
          <li>Nhật ký kỹ thuật để xử lý lỗi và chống lạm dụng, có thể gồm địa chỉ IP.</li>
        </ul>

        <h2>Mục đích sử dụng</h2>
        <p>Dữ liệu dùng để đăng nhập, lưu tiến độ học, trả lời câu hỏi của bạn qua trợ lý AI, gợi ý lộ trình học và giữ an toàn cho hệ thống. Chúng tôi không dùng dữ liệu cho quảng cáo và không bán dữ liệu.</p>

        <h2>Nơi lưu trữ</h2>
        <p>Cơ sở dữ liệu và tệp bạn tải lên nằm trên máy chủ của dự án, thuê của Microsoft Azure tại khu vực Đông Á. Nhóm có tạo bản sao lưu cơ sở dữ liệu khi cập nhật hệ thống.</p>

        <h2>Thời gian lưu và xóa tài khoản</h2>
        <p>Dữ liệu được giữ khi tài khoản còn hoạt động. Bạn có thể xóa tài khoản trong phần cài đặt tài khoản bằng cách nhập mật khẩu. Khi đó bạn bị đăng xuất và không đăng nhập lại được, nhưng hồ sơ không bị xóa hẳn ngay: một số dữ liệu vẫn còn trong cơ sở dữ liệu và bản sao lưu.</p>
        <p>Nếu bạn muốn xóa hẳn dữ liệu, hoặc tài khoản của bạn chỉ đăng nhập bằng Google nên không có mật khẩu, hãy gửi yêu cầu theo mục Liên hệ.</p>

        <h2>Đăng nhập bằng Google</h2>
        <p>Khi bạn đăng nhập bằng Google, chúng tôi yêu cầu quyền xem email và hồ sơ cơ bản. Chúng tôi chỉ lưu tên và email, không lưu ảnh hồ sơ. Chúng tôi không đọc hay thay đổi dữ liệu nào khác trong tài khoản Google của bạn, và không chia sẻ dữ liệu này cho bên thứ ba vì mục đích quảng cáo.</p>

        <h2>Dịch vụ bên thứ ba</h2>
        <ul>
          <li>DeepSeek: khi bạn dùng trợ lý AI, câu hỏi, một phần lịch sử trò chuyện, ghi nhớ đã lưu và các đoạn trích từ tài liệu liên quan được gửi tới DeepSeek để tạo câu trả lời.</li>
          <li>YouTube: bài học có video sẽ tải trình phát từ YouTube ở chế độ tăng cường quyền riêng tư. Công cụ tạo khóa học của người đóng góp có thể gửi từ khóa tìm kiếm tới YouTube.</li>
          <li>Google: xử lý việc đăng nhập nếu bạn chọn đăng nhập bằng Google.</li>
          <li>Gmail: gửi thư xác thực và thư đặt lại mật khẩu tới địa chỉ email của bạn.</li>
          <li>Cloudflare Turnstile: kiểm tra yêu cầu đăng ký, đăng nhập và gửi thư không đến từ chương trình tự động.</li>
        </ul>

        <h2>Cookie</h2>
        <p>Chúng tôi dùng cookie phiên để giữ bạn đăng nhập và cookie chống giả mạo yêu cầu. Trình duyệt của bạn cũng lưu một số thiết lập, ví dụ giao diện sáng tối và bản nháp đang soạn. Ô CAPTCHA của Cloudflare có thể dùng cookie hoặc công nghệ tương tự để chống robot. Chúng tôi không dùng cookie quảng cáo hay công cụ theo dõi.</p>

        <h2>Quyền của bạn</h2>
        <p>Bạn có quyền xem, sửa và yêu cầu xóa dữ liệu của mình. Bạn sửa được hồ sơ trong trang Tài khoản và xóa được cuộc trò chuyện, tài liệu, ghi nhớ hoặc lộ trình trong ứng dụng. Ghi nhớ đã xóa không còn được trợ lý sử dụng nhưng bản ghi vẫn được giữ trong hệ thống.</p>

        <h2>Liên hệ</h2>
        <p>Mọi câu hỏi về dữ liệu, gửi về <a href={`mailto:${CONTACT_EMAIL}`}>{CONTACT_EMAIL}</a>.</p>
      </article>
    </div>
  );
}

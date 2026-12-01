# Mầm Xanh LMS 2.0 — Hệ thống Quản lý Học tập & Tập huấn Kỹ thuật Canh tác Nông nghiệp Công nghệ cao

Đồ án Tốt nghiệp Đại học — Khoa Công nghệ Thông tin, Trường Đại học Đà Lạt (Lớp CTK46A).
Giảng viên hướng dẫn: **Tiến sĩ Trần Ngô Như Khánh**.
Nhóm thực hiện: **2212429 – Nguyễn Đức Nguyên**, **2212484 – Mai Xuân Trưởng**, **2212447 – Nguyễn Ngọc Tuệ Quang**.

---

## 1. Kiến trúc Dự án

- `moodle_custom/`: Mã nguồn 05 plugin tùy biến (`mod/fieldpractice`, `local/mamxanhapp`, `local/mamxanhcert`, `local/agriops`, `local/farmerprofile`), tùy biến `mod/attendance` và child theme `theme/agritrain_child` (chuẩn WCAG 2.2, hỗ trợ Mobile `375px` và song ngữ Việt – Anh).
- `api/` & `public/` & `vercel.json`: Nhánh Cloud Live triển khai trên Vercel Serverless + Supabase PostgreSQL (đồng bộ lai thời gian thực và qua hàng đợi Cron khi mất kết nối).
- `docker-compose.yml` & `Dockerfile` & `docker/`: Hạ tầng Docker Turbo gồm 5 container (`moodle_app`, `moodle_db`, `moodle_cron`, `moodle_redis`, `moodle_proxy`).
- `scripts/cli/` & `tests/e2e/`: Bộ công cụ bảo trì PHP CLI và kịch bản kiểm thử tự động E2E (`verify_full_crawl.mjs`).

---

## 2. Hướng dẫn Khởi chạy Cục bộ (Docker)

Yêu cầu: Docker Desktop / Docker Engine v27+ và Docker Compose v2+.

```bash
# 1. Tạo file cấu hình môi trường từ mẫu (chỉnh sửa mật khẩu/key nếu cần)
cp .env.example .env

# 2. Khởi động toàn bộ 5 container Docker Turbo
docker compose up -d --build

# 3. Truy cập hệ thống
# - Cổng HTTP trực tiếp: http://localhost:8090
# - Cổng HTTPS Caddy:    https://moodle.lvh.me:8443
```

---

## 3. Tài khoản Kiểm thử

| Vai trò | Tên đăng nhập | Ghi chú |
| :--- | :--- | :--- |
| Quản trị viên (Admin) | `admin` | Quản trị toàn hệ thống, kiểm toán hạ tầng (`admin_audit.php`) |
| Cán bộ Kỹ thuật (CBKT) | `cbkt_pilot` | Tạo mã QR thực hành, chấm Rubric 4 tiêu chí, nhân bản khóa học |
| Nông hộ (HTX Lâm Đồng) | `nd_rau_lamdong` | Học 8 khóa CNC, thực hành GPS/Hash Chain, nhật ký VietGAP, chứng chỉ QR |
| Nông hộ (HTX Đơn Dương) | `nd_dau_donduong` | Tài khoản đối chứng đa nông hộ, kiểm tra cô lập dữ liệu |

*(Mật khẩu kiểm thử được cấu hình trong bộ seed nội bộ hoặc cấp kèm hồ sơ bàn giao).*

---

## 4. Nhánh Cloud Live & Kiểm thử Tự động E2E

- **Cloud Portal (Vercel + Supabase):** https://mam-xanh-lms-2-0.vercel.app/
- **Kiểm thử hồi quy toàn hệ thống (66 URLs):**

```bash
cd tests/e2e
npm install
node verify_full_crawl.mjs
```

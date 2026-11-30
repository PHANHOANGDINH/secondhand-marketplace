# Thu hút người tham gia đấu giá — kiểm chứng

## Phạm vi (mục 6, gộp "marketing cho phiên đấu giá")
| Tính năng | Hành vi |
|---|---|
| Theo dõi phiên | Nút "Theo dõi phiên" trên trang phiên; số người theo dõi hiện cho mọi người; khách được đưa tới đăng nhập; người bán không tự theo dõi phiên của mình; chỉ phiên sắp diễn ra / đang diễn ra |
| Nhắc người theo dõi | `auctions:remind-watchers` mỗi phút: trước giờ bắt đầu 15 phút (`AUCTION_STARTING`) và trước giờ kết thúc 10 phút (`AUCTION_ENDING`), mỗi người một lần cho mỗi giai đoạn; thông báo dẫn tới `/auctions/{id}` |
| Chống bắn tỉa (soft close) | Trả giá trong 60 giây cuối → giờ kết thúc dời tới 60 giây sau lần trả giá đó (`AUCTION_ANTI_SNIPE_SECONDS`, 0 = tắt); thực hiện trong khóa phiên của `placeBid` |
| Đồng hồ cập nhật | Sự kiện `AuctionBidPlaced` có thêm `ends_at`; frontend đã gộp payload vào phiên nên đồng hồ đếm ngược tự kéo dài |
| Chia sẻ | Nút "Chia sẻ": dùng chia sẻ của hệ điều hành, không có thì chép đường dẫn |
| Đã có sẵn | Thông báo bị trả giá cao hơn (`outbid`), trang chủ có tab Đấu giá, đếm ngược theo giờ máy chủ |

## Backend
- Migration `2026_11_29_500000_create_auction_watchers_table` (unique `auction_id + user_id`, mốc đã nhắc từng giai đoạn).
- `AuctionWatchService` (watch/unwatch/state/remind), dùng `AuctionNotificationService::persist` (khử trùng lặp, broadcast sau commit).
- API: `GET /auctions/{id}/watch` (công khai, có trạng thái của người đang đăng nhập), `POST|DELETE /auctions/{id}/watch`.
- `AuctionService::placeBid`: gia hạn khi trả giá muộn, `ends_at` trong payload (cập nhật test khóa payload cũ).

## Kiểm chứng
| Lệnh | Kết quả |
|---|---|
| `AuctionEngagementTest` + các test `Auction*` cũ | 101/101 đạt, 1070 assertion |
| `vitest run --testTimeout=30000` (toàn bộ) | 635/635 (mới: `AuctionWatch.spec.js` 3). Với timeout mặc định 5 s, vài test cũ bị quá giờ khi máy tải ~94% CPU (container của dự án khác cùng chạy) |
| Migration DB dev | `.runtime/auction-watch-backup.sql`; 44/44 bảng cũ không đổi; thêm `auction_watchers`; rollback trên DB test đạt |

## Giới hạn / ý tưởng tiếp
- Chưa có ảnh xem trước khi dán link lên mạng xã hội (cần render phía server cho thẻ Open Graph).
- Chưa có email tổng hợp hằng tuần, phiên nổi bật trả phí, voucher cho lần trả giá đầu (có thể nối với nhiệm vụ voucher).
- Soft close không giới hạn số lần gia hạn (phiên kéo dài khi còn người trả giá).

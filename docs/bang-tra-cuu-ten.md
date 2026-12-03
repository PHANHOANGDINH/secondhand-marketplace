# Bảng tra cứu tên Anh - Việt

Tên file, class và hàm trong code giữ nguyên tiếng Anh. Bảng này giải thích từng tên; nội dung giống chú thích tiếng Việt đặt ngay trong code.

Cách tra nhanh: nhấn Ctrl+F rồi gõ tên tiếng Anh hoặc nghĩa tiếng Việt.

## Từ thường gặp trong tên

| Từ | Nghĩa |
| --- | --- |
| Address | Địa chỉ |
| Advisor | Chatbot tư vấn giá (Passi) |
| Appeal | Kháng nghị |
| Auction / Bid | Phiên đấu giá / lượt trả giá |
| Audit | Nhật ký thao tác |
| Cart / Checkout | Giỏ hàng / đặt hàng |
| Category | Danh mục |
| Claim | Báo đã chuyển khoản (phí sàn), hoặc quyền giữ sản phẩm (đấu giá) |
| Commission / Fee | Hoa hồng / phí sàn |
| Conversation / Message | Hội thoại / tin nhắn |
| Inventory / Stock | Tồn kho |
| Ledger | Sổ công nợ |
| Mission | Nhiệm vụ nhận voucher |
| Moderate | Quản trị viên duyệt, khóa, ẩn |
| Offer | Đề nghị giá (thương lượng) |
| Order / ShopOrder | Đơn hàng / phần đơn của một gian hàng |
| Payment / Reconciliation | Thanh toán / đối soát |
| Product / Listing | Sản phẩm / tin đăng |
| Recommendation | Gợi ý sản phẩm |
| Report | Báo cáo vi phạm (riêng SellerReportRange là báo cáo thống kê) |
| Return / Refund | Trả hàng / hoàn tiền |
| Review / Rating | Đánh giá / số sao |
| Seller / Buyer | Người bán / người mua |
| Settle | Chốt sổ |
| Shop | Gian hàng |
| Wallet | Kho voucher |
| Watch | Theo dõi phiên đấu giá |
| Wishlist / Favorite | Yêu thích |

## Động từ thường gặp trong tên hàm

| Từ | Nghĩa |
| --- | --- |
| index | Lấy danh sách |
| show | Xem chi tiết |
| store / create | Tạo mới |
| update | Sửa |
| destroy / delete / remove | Xóa, gỡ |
| __invoke | Hàm duy nhất của controller chỉ có một việc |
| list... / get... | Lấy danh sách / lấy một mục |
| submit / decide | Gửi duyệt / ra quyết định |
| lock | Khóa dòng dữ liệu để tránh sửa cùng lúc (trong PlatformFeeService là khóa gian hàng) |
| notify / persist | Gửi thông báo / lưu thông báo |
| use... | Composable của Vue |

## Backend: Service (xử lý nghiệp vụ)

| Tên | Nghĩa |
| --- | --- |
| [**AddressService**](../backend/app/Services/AddressService.php) | **Quản lý sổ địa chỉ của người dùng; luôn giữ đúng một địa chỉ mặc định.** |
| `lockOwner()` | Khóa dòng tài khoản và kiểm tra tài khoản còn hoạt động. |
| `normalizeDefault()` | Bảo đảm có đúng một địa chỉ mặc định (lấy địa chỉ cũ nhất nếu chưa có). |
| `create()` | Thêm địa chỉ mới. |
| `update()` | Sửa địa chỉ của chính người dùng. |
| `setDefault()` | Đặt làm địa chỉ mặc định. |
| `delete()` | Xóa địa chỉ, rồi chọn lại địa chỉ mặc định nếu cần. |
| [**AdminActionCenterService**](../backend/app/Services/AdminActionCenterService.php) | **Đếm các việc đang chờ quản trị viên xử lý.** |
| `flaggedOwners()` | Những tài khoản bị báo cáo nhiều lần trong khoảng thời gian cấu hình. |
| `unresolvedPayments()` | Các khoản thanh toán cần đối soát mà chưa xử lý. |
| `overdueAuctions()` | Các phiên đấu giá đã quá giờ kết thúc nhưng chưa được đóng. |
| `settlement()` | Lọc phiên đã kết thúc theo tình trạng chốt: không có người thắng, đã tạo đơn, chờ thanh toán, hết hạn. |
| `summary()` | Tổng hợp số lượng từng loại việc cần xử lý. |
| [**AdminDashboardService**](../backend/app/Services/AdminDashboardService.php) | **Số liệu tổng quan cho trang quản trị.** |
| `summary()` | Đếm người dùng, gian hàng, sản phẩm, đơn hàng và tính doanh thu. |
| `revenueByMonth()` | Doanh thu hàng hóa đã hoàn tất của 6 tháng gần nhất (giờ Việt Nam). |
| [**AdminNotificationService**](../backend/app/Services/AdminNotificationService.php) | **Gửi thông báo cho mọi quản trị viên khi có việc mới.** |
| `reported()` | Báo có báo cáo vi phạm mới. |
| `productToReview()` | Báo có tin đăng cần duyệt (người bán xin mở lại, hoặc bị ẩn vì nhiều báo cáo). |
| `shopAppeal()` | Báo có gian hàng gửi kháng nghị. |
| `returnDisputed()` | Báo có yêu cầu trả hàng bị khiếu nại. |
| `paymentToReconcile()` | Báo có thanh toán ZaloPay cần đối soát thủ công. |
| `feeClaim()` | Báo người bán đã chuyển khoản phí sàn, cần đối chiếu. |
| `send()` | Ghi một thông báo cho từng quản trị viên, không gửi trùng. |
| [**AdminOrderQuery**](../backend/app/Services/AdminOrderQuery.php) | **Câu truy vấn danh sách đơn hàng cho quản trị viên.** |
| `apply()` | Lọc đơn theo trạng thái, người mua và khoảng ngày. |
| [**AdminUserService**](../backend/app/Services/AdminUserService.php) | **Quản trị viên tìm kiếm, khóa và mở khóa tài khoản.** |
| `query()` | Danh sách người dùng có lọc theo vai trò, trạng thái, từ khóa, bị báo cáo nhiều. |
| `moderate()` | Đổi trạng thái tài khoản; không cho khóa quản trị viên hoạt động cuối cùng. |
| [**AdvisorCatalog**](../backend/app/Services/AdvisorCatalog.php) | **Nguồn dữ liệu chatbot có thể gợi ý: tin đang bán và phiên đấu giá sắp hoặc đang diễn ra.** |
| `listings()` | Các tin mua được ngay theo giá niêm yết. |
| `auctions()` | Các phiên đấu giá sắp hoặc đang diễn ra. |
| `documents()` | Toàn bộ tài liệu cần đưa vào chỉ mục tìm kiếm. |
| `fresh()` | Đọc lại giá và tình trạng mới nhất của các tài liệu tìm được; bỏ món không còn bán. |
| `promoted()` | Các phiên đấu giá sắp kết thúc sớm nhất để giới thiệu thêm. |
| `preload()` | Nạp sẵn danh mục và gian hàng để tránh truy vấn lặp. |
| `stable()` | Phần mô tả ít thay đổi của sản phẩm, dùng để tạo vector. |
| `money()` | Định dạng số tiền kiểu Việt Nam. |
| `time()` | Định dạng ngày giờ theo giờ Việt Nam. |
| [**AdvisorIndexService**](../backend/app/Services/AdvisorIndexService.php) | **Xây dựng chỉ mục tìm kiếm (vector) cho chatbot tư vấn giá.** |
| `eligible()` | Các món đã bán thành công và không bị hoàn tiền. |
| `sync()` | Cập nhật chỉ mục: thêm mới, sửa thay đổi, xóa món không còn phù hợp. |
| `syncCatalog()` | Đồng bộ phần tin đang bán và phiên đấu giá. |
| `syncOrders()` | Đồng bộ phần món đã bán trong đơn hoàn tất. |
| `describe()` | Viết mô tả ẩn danh cho từng món đã bán (không đọc dữ liệu người mua). |
| [**AdvisorService**](../backend/app/Services/AdvisorService.php) | **Chatbot Passi tư vấn giá: tìm dữ liệu liên quan trên sàn rồi nhờ Gemini trả lời (RAG).** |
| `ask()` | Trả lời một câu hỏi, có thể kèm ảnh món đồ và lịch sử hội thoại. |
| `describe()` | Nhờ Gemini mô tả món đồ trong ảnh bằng một dòng; null nếu không thấy món đồ nào. |
| `rank()` | Chọn các tài liệu gần nghĩa với câu hỏi nhất. |
| `numbered()` | Đánh số nguồn [1], [2]… theo thứ tự các mục. |
| `context()` | Ghép các nguồn thành đoạn dữ liệu gửi cho Gemini. |
| `sources()` | Danh sách nguồn hiển thị dưới câu trả lời. |
| `plain()` | Bỏ định dạng Markdown khỏi câu trả lời. |
| `withoutCitations()` | Bỏ các dấu trích dẫn [1], [2] khỏi câu trả lời. |
| `cosine()` | Tính độ giống nhau (cosine) giữa hai vector. |
| [**AuctionCheckoutService**](../backend/app/Services/AuctionCheckoutService.php) | **Người thắng đấu giá đặt hàng.** |
| `checkout()` | Tạo đơn hàng từ phiên đã thắng; gửi lại cùng yêu cầu thì trả về đơn cũ. |
| [**AuctionNotificationService**](../backend/app/Services/AuctionNotificationService.php) | **Thông báo liên quan đến đấu giá.** |
| `persist()` | Lưu một thông báo (không trùng), phát đi sau khi giao dịch DB thành công. |
| `outbid()` | Báo cho người vừa bị trả giá cao hơn. |
| `finalized()` | Báo kết quả phiên cho người thắng, người bán và những người đã trả giá. |
| `cancelled()` | Báo phiên đã bị hủy. |
| `checkoutUnavailable()` | Báo người thắng không thể thanh toán vì sản phẩm đã bị gỡ. |
| `orderCreated()` | Báo đơn hàng của phiên đấu giá đã được tạo. |
| `remind()` | Nhắc người thắng sắp hết hạn thanh toán (mỗi phiên một lần). |
| [**AuctionService**](../backend/app/Services/AuctionService.php) | **Nghiệp vụ đấu giá: tạo phiên, trả giá, bắt đầu, kết thúc, hủy.** |
| `publicQuery()` | Các phiên đấu giá được hiển thị công khai. |
| `context()` | Khóa tài khoản, gian hàng, danh mục, sản phẩm theo đúng thứ tự và kiểm tra sản phẩm còn bán được. |
| `create()` | Người bán tạo phiên đấu giá. |
| `placeBid()` | Trả giá; nếu trả ở những giây cuối thì phiên được kéo dài thêm. |
| `start()` | Chuyển phiên sang đang diễn ra khi đến giờ. |
| `cancel()` | Người bán hủy phiên khi chưa có ai trả giá. |
| `cancelByAdmin()` | Quản trị viên hủy phiên, kể cả khi đã có người trả giá. |
| `cancelForSuspendedShop()` | Hủy mọi phiên đang mở của gian hàng bị khóa. |
| `close()` | Nơi duy nhất chuyển phiên sang trạng thái đã hủy. |
| `finalize()` | Kết thúc phiên đã hết giờ và chọn người thắng. |
| `acceptHighestBid()` | "Bán ngay": người bán chốt giá cao nhất và kết thúc phiên sớm. |
| `end()` | Nơi duy nhất chuyển phiên sang trạng thái đã kết thúc. |
| `minimumNextBid()` | Giá tối thiểu của lượt trả tiếp theo; null nếu phiên đã đóng. |
| `statusChanged()` | Phát sự kiện đổi trạng thái phiên cho người đang xem. |
| [**AuctionWatchService**](../backend/app/Services/AuctionWatchService.php) | **Theo dõi phiên đấu giá và gửi lời nhắc.** |
| `watch()` | Bắt đầu theo dõi một phiên. |
| `unwatch()` | Bỏ theo dõi. |
| `state()` | Người xem có đang theo dõi không và tổng số người theo dõi. |
| `remind()` | Gửi lời nhắc trước khi phiên bắt đầu và trước khi kết thúc. |
| [**AuditService**](../backend/app/Services/AuditService.php) | **Ghi nhật ký thao tác (ai làm gì, từ trạng thái nào sang trạng thái nào, lý do).** |
| `record()` | Ghi một dòng nhật ký. |
| [**AvatarService**](../backend/app/Services/AvatarService.php) | **Ảnh đại diện của người dùng.** |
| `replace()` | Thay ảnh đại diện mới và xóa ảnh cũ. |
| `remove()` | Gỡ ảnh đại diện. |
| `swap()` | Đổi đường dẫn ảnh trong DB và trả về đường dẫn cũ. |
| [**CartService**](../backend/app/Services/CartService.php) | **Giỏ hàng của người mua.** |
| `activeBuyer()` | Chặn tài khoản bị khóa hoặc đã xóa. |
| `lockedCart()` | Lấy giỏ hàng kèm khóa, tạo mới nếu chưa có. |
| `read()` | Đọc giỏ hàng: từng món, tổng số lượng, tổng tiền. |
| `describe()` | Tính giá từng món và lý do không mua được (hết hàng, đang đấu giá, đang giữ cho người khác…). |
| `add()` | Thêm sản phẩm vào giỏ. |
| `update()` | Đổi số lượng một món. |
| `write()` | Phần chung của thêm và sửa: khóa dữ liệu, kiểm tra tồn kho rồi lưu. |
| `remove()` | Bỏ một món khỏi giỏ. |
| `clear()` | Xóa sạch giỏ hàng. |
| [**CategoryService**](../backend/app/Services/CategoryService.php) | **Danh mục sản phẩm (tối đa ba cấp).** |
| `publicQuery()` | Các danh mục đang hoạt động, kể cả mọi danh mục cha. |
| `validateTree()` | Kiểm tra cây danh mục không bị vòng lặp và không quá ba cấp. |
| `save()` | Tạo hoặc sửa danh mục. |
| `delete()` | Xóa danh mục khi không có danh mục con và sản phẩm. |
| [**CheckoutService**](../backend/app/Services/CheckoutService.php) | **Đặt hàng từ giỏ.** |
| `checkout()` | Kiểm tra lại giá, tồn kho, voucher rồi tạo đơn; gửi lại cùng khóa thì trả về đơn cũ. |
| [**CommissionService**](../backend/app/Services/CommissionService.php) | **Hoa hồng của sàn và công nợ với từng gian hàng.** |
| `rate()` | Tỷ lệ hoa hồng lấy từ cấu hình. |
| `figures()` | Tính doanh thu, hoa hồng và số tiền phải trả của một phần đơn. |
| `settleDue()` | Chốt sổ các đơn đã qua hạn trả hàng. |
| `balance()` | Số dư ròng giữa sàn và gian hàng. |
| `position()` | Tách riêng: sàn nợ gian hàng bao nhiêu, gian hàng nợ phí sàn bao nhiêu. |
| `recordPayment()` | Ghi nhận một khoản chuyển khoản giữa sàn và gian hàng. |
| `notify()` | Báo cho chủ gian hàng về khoản tiền vừa ghi nhận. |
| [**DecimalPrice**](../backend/app/Services/DecimalPrice.php) | **Quy tắc kiểm tra số tiền hợp lệ (DECIMAL 15,2).** |
| `valid()` | Chuỗi có đúng định dạng số tiền hay không. |
| `validate()` | Kiểm tra số tiền gửi lên, báo lỗi nếu sai hoặc nhỏ hơn mức tối thiểu. |
| [**EmailVerificationService**](../backend/app/Services/EmailVerificationService.php) | **Xác minh email bằng đường dẫn có chữ ký hoặc mã 6 số.** |
| `send()` | Gửi email kèm mã và đường dẫn mới. |
| `resend()` | Gửi lại cho tài khoản chưa xác minh; email khác thì bỏ qua, không báo gì. |
| `verifyLink()` | Xác minh bằng đường dẫn trong email. |
| `verifyCode()` | Xác minh bằng mã 6 số; nhập sai quá số lần cho phép thì mã mất hiệu lực. |
| `confirm()` | Đánh dấu email đã xác minh. |
| `issueCode()` | Tạo mã mới, chỉ lưu dạng băm. |
| `link()` | Tạo đường dẫn xác minh có chữ ký và thời hạn. |
| `linkMinutes()` | Số phút đường dẫn còn hiệu lực. |
| `codeMinutes()` | Số phút mã còn hiệu lực. |
| [**FeePaymentClaimService**](../backend/app/Services/FeePaymentClaimService.php) | **Người bán báo đã chuyển khoản phí sàn, quản trị viên xác nhận hoặc từ chối.** |
| `submit()` | Người bán gửi báo chuyển khoản (có thể kèm ảnh biên lai). |
| `decide()` | Quản trị viên xác nhận hoặc từ chối. |
| `storeReceipt()` | Lưu ảnh biên lai ở nơi riêng tư. |
| `notifyRejected()` | Báo người bán khoản chuyển chưa được xác nhận. |
| [**FixedPriceEligibility**](../backend/app/Services/FixedPriceEligibility.php) | **Kiểm tra sản phẩm có đang bị giữ cho đấu giá hay không.** |
| `claims()` | Các phiên đấu giá đang giữ sản phẩm. |
| `assertAvailable()` | Báo lỗi nếu sản phẩm đang được giữ cho đấu giá. |
| [**GeminiClient**](../backend/app/Services/GeminiClient.php) | **Gọi API Gemini của Google: tạo vector và sinh câu trả lời.** |
| `configured()` | Đã cấu hình khóa API hay chưa. |
| `embeddingModel()` | Tên mô hình tạo vector. |
| `embedDocuments()` | Tạo vector cho nhiều tài liệu. |
| `embedQuery()` | Tạo vector cho câu hỏi. |
| `generate()` | Sinh câu trả lời từ hội thoại (có thể kèm ảnh). |
| `legacyEmbedding()` | Có phải mô hình vector đời cũ (khác cách truyền tham số) không. |
| `batchEmbed()` | Gửi một lô văn bản để lấy vector. |
| `post()` | Gửi yêu cầu HTTP tới Gemini và xử lý lỗi. |
| [**GoogleSignInService**](../backend/app/Services/GoogleSignInService.php) | **Đăng nhập bằng Google.** |
| `configured()` | Đã cấu hình Google client id hay chưa. |
| `verify()` | Kiểm tra token với Google và lấy thông tin tài khoản; null nếu không hợp lệ. |
| `resolve()` | Tìm tài khoản tương ứng, liên kết theo email hoặc tạo mới. |
| `findOrCreate()` | Tìm theo Google id, rồi theo email, cuối cùng mới tạo tài khoản. |
| `create()` | Tạo tài khoản mới từ thông tin Google. |
| [**MessagingService**](../backend/app/Services/MessagingService.php) | **Tin nhắn giữa người mua và người bán.** |
| `start()` | Mở hội thoại với người bán (dùng lại nếu đã có). |
| `forUser()` | Các hội thoại của một người dùng. |
| `unread()` | Điều kiện lọc tin nhắn chưa đọc. |
| `unreadTotal()` | Tổng số tin chưa đọc. |
| `productContexts()` | Gắn thông tin sản phẩm còn công khai vào từng hội thoại. |
| `send()` | Gửi tin nhắn chữ, ảnh hoặc video. |
| `storeAttachments()` | Kiểm tra và lưu tệp đính kèm (tối đa 5 ảnh hoặc 1 video). |
| `markRead()` | Đánh dấu đã đọc đến một tin nhắn. |
| [**OrderCreator**](../backend/app/Services/OrderCreator.php) | **Ghi đơn hàng xuống DB (dùng chung cho giỏ hàng và đấu giá).** |
| `create()` | Tạo đơn, tách theo từng gian hàng, trừ tồn kho và tạo lượt thanh toán. |
| [**OrderLocks**](../backend/app/Services/OrderLocks.php) | **Khóa dữ liệu theo một thứ tự cố định để tránh deadlock.** |
| `accounts()` | Khóa các tài khoản theo id tăng dần. |
| `active()` | Chặn tài khoản bị khóa hoặc đã xóa. |
| `categories()` | Khóa và lấy toàn bộ danh mục. |
| `eligible()` | Gian hàng, chủ gian hàng và danh mục có đang cho phép bán không. |
| `transaction()` | Chạy giao dịch DB, thử lại khi deadlock; vẫn lỗi thì trả 409. |
| [**OrderNotificationService**](../backend/app/Services/OrderNotificationService.php) | **Thông báo về đơn hàng và trả hàng.** |
| `placed()` | Báo đơn vừa được đặt. |
| `paid()` | Báo đơn đã thanh toán qua ZaloPay. |
| `statusChanged()` | Báo đơn đổi trạng thái cho bên còn lại. |
| `returnChanged()` | Báo các bước của yêu cầu trả hàng. |
| `sellers()` | Gửi thông báo cho mọi người bán trong đơn. |
| `extra()` | Thông tin đơn đính kèm thông báo. |
| `persist()` | Lưu một thông báo, không gửi trùng. |
| [**OrderSummary**](../backend/app/Services/OrderSummary.php) | **Tính trạng thái chung và các khoản tiền của đơn.** |
| `overallStatus()` | Trạng thái chung của đơn, suy ra từ các phần theo gian hàng. |
| `amounts()` | Số tiền phải trả, đã thu, còn thiếu và trạng thái thanh toán. |
| `filter()` | Lọc danh sách đơn theo trạng thái chung. |
| `checked()` | Chặn số tiền vượt giới hạn lưu trữ. |
| `shipping()` | Địa chỉ giao hàng đã lưu trong đơn. |
| [**PaymentReconciliationService**](../backend/app/Services/PaymentReconciliationService.php) | **Đối soát khoản tiền ZaloPay về muộn, khi đơn không còn nhận thanh toán.** |
| `canKeep()` | Có thể giữ khoản tiền này cho đơn hay không. |
| `resolve()` | Ghi quyết định của quản trị viên: giữ tiền hoặc đã hoàn ngoài hệ thống. |
| [**PlatformFeeService**](../backend/app/Services/PlatformFeeService.php) | **Hạn đóng phí sàn, nhắc nợ và khóa gian hàng quá hạn.** |
| `dueDay()` | Ngày đến hạn trong tháng. |
| `local()` | Đổi thời điểm sang giờ Việt Nam. |
| `overdueCutoff()` | Mốc thời gian: phí chốt trước mốc này là đã quá hạn. |
| `owedBefore()` | Phí còn nợ của các đơn chốt trước một mốc. |
| `overdue()` | Số phí đang quá hạn. |
| `nextDue()` | Ngày đến hạn kế tiếp và số tiền cần đóng. |
| `enforce()` | Tác vụ định kỳ: nhắc gian hàng sắp đến hạn, khóa gian hàng quá hạn. |
| `releaseIfPaid()` | Mở lại gian hàng khi đã đóng đủ phí quá hạn. |
| `activeOwing()` | Các gian hàng đang hoạt động còn nợ phí. |
| `lock()` | Khóa một gian hàng vì nợ phí quá hạn. |
| `money()` | Định dạng số tiền kiểu Việt Nam. |
| `notify()` | Gửi một thông báo cho chủ gian hàng, không gửi trùng. |
| [**PriceOfferService**](../backend/app/Services/PriceOfferService.php) | **Thương lượng giá giữa người mua và người bán.** |
| `actions()` | Các thao tác mà người mua hoặc người bán được làm lúc này. |
| `heldForOthers()` | Số lượng đang giữ cho người mua khác. |
| `deals()` | Các mức giá đã chốt còn hiệu lực của người mua. |
| `unitPrice()` | Đơn giá áp dụng: giá đã chốt hoặc giá niêm yết, lấy giá thấp hơn. |
| `state()` | Tình trạng thương lượng hiển thị trên trang sản phẩm. |
| `make()` | Người mua gửi đề nghị giá. |
| `act()` | Thực hiện một bước: đồng ý, trả giá lại, từ chối hoặc hủy. |
| `ordered()` | Đánh dấu giá đã chốt được dùng để đặt hàng. |
| `expireDue()` | Đóng các thương lượng quá hạn và báo cho người liên quan. |
| `expireStale()` | Chuyển các dòng quá hạn sang trạng thái hết hạn. |
| `authorize()` | Kiểm tra đúng người mua hoặc chủ gian hàng. |
| `lock()` | Khóa tài khoản, gian hàng, sản phẩm và các đề nghị giá. |
| `assertOnSale()` | Báo lỗi nếu sản phẩm không còn bán. |
| `counterPrice()` | Kiểm tra giá người bán đưa lại. |
| `reofferPrice()` | Kiểm tra giá người mua đưa lại. |
| `money()` | Kiểm tra và chuẩn hóa số tiền. |
| `transaction()` | Chạy trong giao dịch DB có thử lại. |
| `notify()` | Báo cho bên còn lại. |
| `persist()` | Lưu một thông báo, không gửi trùng. |
| [**PriceSuggestionService**](../backend/app/Services/PriceSuggestionService.php) | **Gợi ý khoảng giá cho tin đăng mới, dựa trên dữ liệu thật của sàn.** |
| `suggest()` | Tính giá thấp, trung vị và cao từ các món tương tự. |
| `samples()` | Lấy mẫu: món đã bán trong một năm và tin đang đăng. |
| `tokens()` | Tách tên sản phẩm thành các từ có nghĩa. |
| `quantile()` | Lấy giá tại một phân vị. |
| `round()` | Làm tròn đến nghìn đồng. |
| [**ProductImageService**](../backend/app/Services/ProductImageService.php) | **Ảnh của sản phẩm.** |
| `storeImage()` | Kiểm tra, mã hóa lại rồi lưu một ảnh. |
| `cleanupUnreferenced()` | Xóa tệp ảnh không còn nơi nào dùng. |
| `normalize()` | Đánh lại thứ tự và giữ đúng một ảnh chính. |
| `changed()` | Ghi nhật ký thay đổi ảnh. |
| `upload()` | Tải lên nhiều ảnh (tối đa 8 ảnh một sản phẩm). |
| `update()` | Đặt ảnh chính hoặc đổi vị trí một ảnh. |
| `applyOrder()` | Lưu thứ tự ảnh. |
| `reorder()` | Sắp xếp lại toàn bộ ảnh. |
| `delete()` | Xóa một ảnh. |
| [**ProductLocks**](../backend/app/Services/ProductLocks.php) | **Khóa sản phẩm và dữ liệu liên quan trước khi sửa.** |
| `lock()` | Khóa tài khoản, gian hàng, danh mục, sản phẩm rồi kiểm tra quyền. |
| `validateCategory()` | Kiểm tra danh mục (và danh mục cha) đang hoạt động. |
| [**ProductQuery**](../backend/app/Services/ProductQuery.php) | **Câu truy vấn tìm kiếm và lọc sản phẩm.** |
| `publicVisible()` | Các sản phẩm được hiển thị công khai: còn hàng, gian hàng và danh mục đang hoạt động. |
| `related()` | Nạp kèm gian hàng, danh mục, ảnh, đánh giá, phiên đấu giá. |
| `inProvince()` | Chỉ lấy sản phẩm của gian hàng trong một tỉnh, thành phố. |
| `sellerStats()` | Thêm điểm đánh giá của gian hàng. |
| `publicVideos()` | Điều kiện "có video" hiển thị công khai. |
| `apply()` | Áp dụng từ khóa, bộ lọc và cách sắp xếp. |
| [**ProductService**](../backend/app/Services/ProductService.php) | **Tin đăng của người bán: tạo, sửa, đăng, ẩn, xóa, duyệt.** |
| `create()` | Tạo tin ở trạng thái nháp. |
| `update()` | Sửa tin hoặc tồn kho; hết hàng thì chuyển sang đã bán. |
| `reopenStatus()` | Trạng thái của tin đã bán hết khi nhập thêm hàng. |
| `requirePublishable()` | Kiểm tra tin đủ điều kiện đăng bán. |
| `action()` | Người bán đăng, ẩn hoặc xin mở lại tin. |
| `moderate()` | Quản trị viên duyệt hoặc gỡ tin. |
| `delete()` | Xóa tin (xóa mềm). |
| `normalizeCompareAt()` | Chuẩn hóa giá trước khi giảm. |
| `assertCompareAt()` | Giá trước khi giảm phải cao hơn giá bán. |
| [**ProductVideoService**](../backend/app/Services/ProductVideoService.php) | **Video của sản phẩm.** |
| `normalize()` | Đánh lại thứ tự và chọn video chính. |
| `changed()` | Ghi nhật ký thay đổi video. |
| `upload()` | Tải lên một video MP4 hoặc WebM (tối đa 3 video một sản phẩm). |
| `update()` | Sửa tiêu đề, mô tả, trạng thái, thứ tự hoặc đặt làm video chính. |
| `delete()` | Xóa video. |
| `cleanup()` | Xóa tệp video không còn dùng. |
| [**RecommendationService**](../backend/app/Services/RecommendationService.php) | **Gợi ý sản phẩm cho từng người.** |
| `forUser()` | Danh sách gợi ý của một người dùng hoặc khách, kèm lý do. |
| `similar()` | Sản phẩm tương tự một sản phẩm. |
| `rank()` | Chấm điểm và xếp hạng các sản phẩm ứng viên. |
| `candidates()` | Chọn sản phẩm ứng viên: phổ biến nhất rồi đến mới nhất. |
| `orderLines()` | Các món được mua gần đây (không tính đơn hủy). |
| `signals()` | Sở thích suy ra từ lượt xem, yêu thích, đơn mua và từ khóa đã tìm. |
| `categoryAffinity()` | Điểm quan tâm đến danh mục, có tính danh mục họ hàng. |
| `keywordMatch()` | Mức khớp giữa sản phẩm và từ khóa đã tìm. |
| `reason()` | Câu giải thích vì sao sản phẩm được gợi ý. |
| [**RecommendationSignals**](../backend/app/Services/RecommendationSignals.php) | **Ghi lại hành vi để phục vụ gợi ý (chỉ với người đã đăng nhập).** |
| `recordView()` | Ghi lượt xem sản phẩm, không ghi trùng trong thời gian ngắn. |
| `recordSearch()` | Ghi từ khóa đã tìm. |
| [**ReportService**](../backend/app/Services/ReportService.php) | **Báo cáo vi phạm.** |
| `publicTargets()` | Nội dung công khai có thể bị báo cáo: sản phẩm, gian hàng, bình luận video. |
| `create()` | Gửi báo cáo mới. |
| `moderate()` | Quản trị viên đổi trạng thái hoặc ghi chú báo cáo. |
| `hideWhenReportedEnough()` | Tự ẩn tin khi đủ số người báo cáo. |
| `notify()` | Báo kết quả cho người gửi báo cáo. |
| `targetOwners()` | Chủ của từng nội dung bị báo cáo. |
| `decorate()` | Gắn thông tin nội dung bị báo cáo để hiển thị. |
| [**ReturnService**](../backend/app/Services/ReturnService.php) | **Trả hàng và hoàn tiền sau khi đã nhận hàng.** |
| `paidAmount()` | Số tiền thực trả của một món, sau khi chia đều giảm giá. |
| `fee()` | Phí trả hàng người mua phải chịu khi đổi ý. |
| `quote()` | Thông tin trước khi yêu cầu trả: hạn cuối, số tiền, phí. |
| `actionsFor()` | Các thao tác mà một bên được làm lúc này. |
| `disputable()` | Có thể khiếu nại lên quản trị viên hay không. |
| `request()` | Người mua gửi yêu cầu trả hàng kèm ảnh bằng chứng. |
| `act()` | Thực hiện một bước: duyệt, từ chối, gửi hàng, nhận hàng, hoàn tiền, khiếu nại, hủy. |
| `setFeePayer()` | Quản trị viên quyết định bên chịu phí. |
| `restock()` | Cộng lại tồn kho khi người bán nhận lại hàng. |
| `authorize()` | Kiểm tra đúng người mua, người bán hoặc quản trị viên. |
| `storeImages()` | Lưu ảnh bằng chứng ở nơi riêng tư. |
| `deleteImages()` | Xóa ảnh khi gửi yêu cầu thất bại. |
| `visibleTo()` | Người dùng có được xem yêu cầu này không. |
| `ceilCents()` | Làm tròn lên đến hai chữ số thập phân. |
| [**ReviewService**](../backend/app/Services/ReviewService.php) | **Đánh giá sản phẩm của người đã mua.** |
| `published()` | Điều kiện đánh giá được hiển thị công khai. |
| `withSummary()` | Thêm số lượt và điểm đánh giá trung bình vào sản phẩm. |
| `eligibleItems()` | Các món người mua đã nhận và có thể đánh giá. |
| `describeItem()` | Đánh dấu món có thể đánh giá hoặc sửa đánh giá. |
| `create()` | Viết đánh giá. |
| `update()` | Sửa đánh giá của mình. |
| `attachVideo()` | Gắn hoặc thay video của đánh giá. |
| `removeVideo()` | Gỡ video khỏi đánh giá. |
| `cleanupVideo()` | Xóa tệp video không còn dùng. |
| `save()` | Phần chung của tạo và sửa đánh giá. |
| `moderate()` | Quản trị viên ẩn hoặc hiện đánh giá. |
| [**SellerDashboardService**](../backend/app/Services/SellerDashboardService.php) | **Thống kê cho người bán.** |
| `ownShop()` | Gian hàng của người dùng hiện tại. |
| `within()` | Lọc theo khoảng ngày báo cáo. |
| `completed()` | Các đơn hoàn tất trong kỳ. |
| `counts()` | Đếm số lượng theo từng trạng thái. |
| `totals()` | Tổng doanh thu và số đơn hoàn tất. |
| `dashboard()` | Số liệu tổng quan của gian hàng. |
| `revenue()` | Doanh thu theo ngày hoặc theo tháng để vẽ biểu đồ. |
| [**SellerInventoryService**](../backend/app/Services/SellerInventoryService.php) | **Tồn kho và việc cần làm của người bán.** |
| `shop()` | Gian hàng của người dùng hiện tại. |
| `inventory()` | Danh sách tồn kho có lọc và sắp xếp. |
| `actionableOrders()` | Các đơn người bán cần xử lý. |
| `liveAuctions()` | Các phiên đang diễn ra, có thể chỉ lấy phiên sắp kết thúc. |
| `summary()` | Đếm việc cần làm: sắp hết hàng, chờ xử lý, phiên sắp kết thúc… |
| [**SellerReportRange**](../backend/app/Services/SellerReportRange.php) | **Khoảng ngày của báo cáo, tính theo giờ Việt Nam.** |
| `fromFilters()` | Tạo khoảng ngày từ bộ lọc; mặc định 30 ngày gần nhất. |
| `startUtc()` | Thời điểm bắt đầu theo giờ UTC. |
| `endUtc()` | Thời điểm kết thúc theo giờ UTC (không bao gồm). |
| `toArray()` | Dữ liệu khoảng ngày trả về API. |
| [**ShopAppealService**](../backend/app/Services/ShopAppealService.php) | **Kháng nghị để mở lại gian hàng bị khóa.** |
| `cooldownHours()` | Số giờ phải chờ sau khi bị từ chối. |
| `overview()` | Lý do bị khóa, các vi phạm, kháng nghị đã gửi và khi nào được gửi tiếp. |
| `nextAppealAt()` | Thời điểm được gửi kháng nghị tiếp theo. |
| `submit()` | Chủ gian hàng gửi kháng nghị. |
| `decide()` | Quản trị viên chấp nhận hoặc từ chối. |
| `notify()` | Báo kết quả cho chủ gian hàng. |
| [**ShopOrderService**](../backend/app/Services/ShopOrderService.php) | **Trạng thái của từng phần đơn theo gian hàng.** |
| `transition()` | Chuyển trạng thái đơn (xác nhận, chuẩn bị, giao, hoàn tất, hủy), hoàn tồn kho và cập nhật thanh toán. |
| [**ShopReviewService**](../backend/app/Services/ShopReviewService.php) | **Đánh giá sao cho gian hàng.** |
| `published()` | Điều kiện đánh giá được hiển thị. |
| `completed()` | Các đơn hoàn tất của người mua tại gian hàng. |
| `unrated()` | Các đơn hoàn tất chưa đánh giá. |
| `eligible()` | Người dùng còn đơn để đánh giá hay không. |
| `create()` | Đánh giá cho đơn hoàn tất gần nhất chưa đánh giá. |
| `update()` | Sửa đánh giá của mình. |
| `values()` | Chuẩn hóa số sao và nhận xét. |
| `summary()` | Điểm trung bình, số lượt và phân bố số sao. |
| [**ShopService**](../backend/app/Services/ShopService.php) | **Gian hàng: tạo, sửa, đổi logo, duyệt và khóa.** |
| `publicQuery()` | Các gian hàng đang hoạt động, hiển thị công khai. |
| `create()` | Mở gian hàng (mỗi người một gian hàng). |
| `update()` | Sửa thông tin gian hàng. |
| `replaceLogo()` | Thay logo. |
| `removeLogo()` | Gỡ logo. |
| `swapLogo()` | Đổi đường dẫn logo trong DB và trả về đường dẫn cũ. |
| `submit()` | Gửi duyệt lại gian hàng bị từ chối. |
| `moderate()` | Quản trị viên duyệt, từ chối, khóa hoặc mở lại gian hàng. |
| [**SlugGenerator**](../backend/app/Services/SlugGenerator.php) | **Tạo đường dẫn thân thiện (slug) không trùng.** |
| `generate()` | Tạo slug từ tên, thêm số phía sau nếu đã tồn tại. |
| [**SquarePicture**](../backend/app/Services/SquarePicture.php) | **Xử lý ảnh vuông cho ảnh đại diện và logo.** |
| `store()` | Cắt vuông, vẽ lại rồi lưu ảnh. |
| `discard()` | Xóa ảnh cũ. |
| `redraw()` | Vẽ lại ảnh để bỏ dữ liệu ẩn như vị trí GPS. |
| `upright()` | Xoay ảnh về đúng chiều. |
| [**TemporaryPasswordService**](../backend/app/Services/TemporaryPasswordService.php) | **Mật khẩu tạm cho chức năng "Quên mật khẩu".** |
| `issue()` | Gửi mật khẩu tạm qua email; email không hợp lệ thì bỏ qua, không báo gì. |
| `consume()` | Đăng nhập bằng mật khẩu tạm (dùng một lần, sau đó phải đổi mật khẩu). |
| `discard()` | Hủy mật khẩu tạm khi người dùng đã đăng nhập bằng mật khẩu thật. |
| `generate()` | Tạo mật khẩu ngẫu nhiên dễ đọc. |
| [**VideoCommentService**](../backend/app/Services/VideoCommentService.php) | **Bình luận dưới video.** |
| `publicVideos()` | Các video được hiển thị công khai. |
| `isPublic()` | Video có đang công khai hay không. |
| `context()` | Khóa các dữ liệu liên quan theo đúng thứ tự. |
| `create()` | Viết bình luận. |
| `hide()` | Ẩn bình luận. |
| [**VoucherManagementService**](../backend/app/Services/VoucherManagementService.php) | **Tạo và quản lý mã giảm giá (của gian hàng hoặc của sàn).** |
| `query()` | Danh sách voucher công khai để quản lý. |
| `create()` | Tạo voucher. |
| `update()` | Sửa voucher; đã có người dùng thì không đổi được điều kiện chính. |
| `deactivate()` | Ngừng voucher (không xóa khỏi DB). |
| `same()` | So sánh giá trị mới với giá trị đang lưu. |
| [**VoucherMissionService**](../backend/app/Services/VoucherMissionService.php) | **Nhiệm vụ mua hàng nhận voucher.** |
| `create()` | Tạo nhiệm vụ. |
| `setStatus()` | Bật hoặc tắt nhiệm vụ. |
| `awardDue()` | Tặng voucher cho các đơn đã qua hạn trả hàng. |
| `award()` | Tặng voucher cho một đơn. |
| `code()` | Tạo mã voucher không trùng. |
| `notify()` | Báo người mua vừa được tặng voucher. |
| [**VoucherService**](../backend/app/Services/VoucherService.php) | **Tính giảm giá bằng voucher khi đặt hàng.** |
| `codes()` | Chuẩn hóa các mã đã nhập. |
| `plan()` | Tính giảm giá cho đơn dự kiến và báo lỗi của từng mã. |
| `failed()` | Có mã nào không áp dụng được hay không. |
| `discount()` | Số tiền một voucher giảm được. |
| `allocate()` | Chia tiền giảm của sàn cho từng gian hàng theo tỷ lệ. |
| `commit()` | Ghi nhận voucher đã dùng cho đơn. |
| `release()` | Trả lại lượt dùng voucher khi đơn bị hủy. |
| `cart()` | Tổng tiền theo từng gian hàng trong giỏ. |
| `options()` | Các voucher người mua có thể chọn khi đặt hàng. |
| `preview()` | Xem trước số tiền sau giảm giá, không ghi DB. |
| [**VoucherWalletService**](../backend/app/Services/VoucherWalletService.php) | **Kho voucher của người mua.** |
| `save()` | Lưu voucher vào kho. |
| `wallet()` | Các voucher trong kho kèm tình trạng hiện tại. |
| [**ZaloPayGateway**](../backend/app/Services/ZaloPayGateway.php) | **Giao tiếp trực tiếp với cổng ZaloPay (ký và gửi yêu cầu).** |
| `configured()` | Kiểm tra cấu hình ZaloPay. |
| `amount()` | Đổi số tiền sang số nguyên VND. |
| `safeUrl()` | Kiểm tra đường dẫn thanh toán có đúng của ZaloPay không. |
| `payload()` | Dữ liệu tạo giao dịch, có chữ ký MAC. |
| `create()` | Gửi yêu cầu tạo giao dịch. |
| `query()` | Hỏi trạng thái giao dịch. |
| `send()` | Gửi yêu cầu HTTP tới ZaloPay. |
| `callbackData()` | Kiểm tra chữ ký và đọc dữ liệu ZaloPay gửi về. |
| [**ZaloPayService**](../backend/app/Services/ZaloPayService.php) | **Quy trình thanh toán ZaloPay của đơn hàng.** |
| `newAttempt()` | Tạo một lượt thanh toán mới. |
| `start()` | Gửi lượt thanh toán sang ZaloPay để lấy đường dẫn. |
| `fail()` | Đánh dấu lượt thanh toán thất bại. |
| `callback()` | Nhận kết quả ZaloPay gửi về. |
| `handleCallback()` | Đối chiếu dữ liệu nhận được với lượt thanh toán. |
| `sync()` | Chủ động hỏi ZaloPay để cập nhật trạng thái. |
| `confirm()` | Ghi nhận đã nhận tiền, hoặc chuyển sang đối soát nếu tiền về muộn. |
| `retry()` | Thanh toán lại đơn có lượt trước thất bại. |
| `canRetry()` | Đơn có thể thanh toán lại hay không. |

## Backend: Controller (nhận yêu cầu API)

| Tên | Nghĩa |
| --- | --- |
| [**AddressController**](../backend/app/Http/Controllers/Api/V1/AddressController.php) | **API sổ địa chỉ của người dùng.** |
| `index()` | Danh sách địa chỉ. |
| `store()` | Thêm địa chỉ. |
| `show()` | Xem một địa chỉ. |
| `update()` | Sửa địa chỉ. |
| `setDefault()` | Đặt địa chỉ mặc định. |
| `destroy()` | Xóa địa chỉ. |
| [**AdminActionCenterController**](../backend/app/Http/Controllers/Api/V1/AdminActionCenterController.php) | **API đếm việc cần quản trị viên xử lý.** |
| `__invoke()` | Trả về số lượng từng loại việc. |
| [**AdminAuctionController**](../backend/app/Http/Controllers/Api/V1/AdminAuctionController.php) | **API quản trị phiên đấu giá.** |
| `index()` | Danh sách phiên đấu giá. |
| `cancel()` | Hủy phiên đấu giá. |
| `listing()` | Câu truy vấn phiên kèm sản phẩm, người bán và số lượt trả giá. |
| [**AdminCategoryController**](../backend/app/Http/Controllers/Api/V1/AdminCategoryController.php) | **API quản trị danh mục.** |
| `index()` | Danh sách danh mục. |
| `store()` | Thêm danh mục. |
| `update()` | Sửa danh mục. |
| `destroy()` | Xóa danh mục. |
| [**AdminDashboardController**](../backend/app/Http/Controllers/Api/V1/AdminDashboardController.php) | **API số liệu tổng quan cho quản trị viên.** |
| `__invoke()` | Trả về số liệu tổng quan. |
| [**AdminOrderController**](../backend/app/Http/Controllers/Api/V1/AdminOrderController.php) | **API quản trị đơn hàng (chỉ xem).** |
| `index()` | Danh sách đơn hàng. |
| `show()` | Chi tiết đơn hàng. |
| [**AdminPaymentController**](../backend/app/Http/Controllers/Api/V1/AdminPaymentController.php) | **API đối soát thanh toán.** |
| `index()` | Danh sách giao dịch cần đối soát. |
| `show()` | Chi tiết giao dịch. |
| `resolve()` | Ghi kết quả đối soát. |
| `flagged()` | Các giao dịch từng bị đánh dấu cần đối soát. |
| [**AdminProductController**](../backend/app/Http/Controllers/Api/V1/AdminProductController.php) | **API quản trị tin đăng.** |
| `index()` | Danh sách tin đăng. |
| `show()` | Chi tiết tin đăng. |
| `updateStatus()` | Duyệt hoặc gỡ tin. |
| [**AdminReviewController**](../backend/app/Http/Controllers/Api/V1/AdminReviewController.php) | **API quản trị đánh giá sản phẩm.** |
| `index()` | Danh sách đánh giá. |
| `show()` | Chi tiết đánh giá. |
| `updateStatus()` | Ẩn hoặc hiện đánh giá. |
| [**AdminShopController**](../backend/app/Http/Controllers/Api/V1/AdminShopController.php) | **API quản trị gian hàng.** |
| `index()` | Danh sách gian hàng. |
| `show()` | Chi tiết gian hàng. |
| `updateStatus()` | Duyệt, từ chối, khóa hoặc mở lại gian hàng. |
| [**AdminUserController**](../backend/app/Http/Controllers/Api/V1/AdminUserController.php) | **API quản trị người dùng.** |
| `index()` | Danh sách người dùng. |
| `show()` | Chi tiết người dùng. |
| `updateStatus()` | Khóa hoặc mở khóa tài khoản. |
| [**AdvisorController**](../backend/app/Http/Controllers/Api/V1/AdvisorController.php) | **API chatbot tư vấn giá.** |
| `chat()` | Nhận câu hỏi và trả về câu trả lời kèm nguồn. |
| [**AuctionCheckoutController**](../backend/app/Http/Controllers/Api/V1/AuctionCheckoutController.php) | **API đặt hàng của người thắng đấu giá.** |
| `show()` | Thông tin trước khi đặt hàng. |
| `store()` | Tạo đơn hàng từ phiên đã thắng. |
| [**AuctionController**](../backend/app/Http/Controllers/Api/V1/AuctionController.php) | **API đấu giá cho người mua và người bán.** |
| `index()` | Danh sách phiên công khai. |
| `show()` | Chi tiết phiên. |
| `bids()` | Lịch sử trả giá. |
| `sellerIndex()` | Các phiên của người bán. |
| `sellerShow()` | Chi tiết phiên của người bán. |
| `store()` | Tạo phiên đấu giá. |
| `cancel()` | Người bán hủy phiên. |
| `acceptBid()` | Người bán chốt giá cao nhất ("Bán ngay"). |
| `placeBid()` | Trả giá. |
| [**AuctionWatchController**](../backend/app/Http/Controllers/Api/V1/AuctionWatchController.php) | **API theo dõi phiên đấu giá.** |
| `show()` | Số người theo dõi và tình trạng của người xem. |
| `store()` | Theo dõi phiên. |
| `destroy()` | Bỏ theo dõi. |
| [**AccountPasswordController**](../backend/app/Http/Controllers/Api/V1/Auth/AccountPasswordController.php) | **API đổi mật khẩu khi đã đăng nhập.** |
| `update()` | Đổi mật khẩu. |
| [**AuthController**](../backend/app/Http/Controllers/Api/V1/Auth/AuthController.php) | **API đăng ký, đăng nhập, đăng xuất.** |
| `register()` | Đăng ký tài khoản. |
| `login()` | Đăng nhập bằng email và mật khẩu. |
| `me()` | Thông tin người đang đăng nhập. |
| `logout()` | Đăng xuất. |
| [**EmailVerificationController**](../backend/app/Http/Controllers/Api/V1/Auth/EmailVerificationController.php) | **API xác minh email.** |
| `verify()` | Xác minh bằng đường dẫn trong email. |
| `verifyCode()` | Xác minh bằng mã 6 số. |
| `resend()` | Gửi lại email xác minh. |
| [**GoogleAuthController**](../backend/app/Http/Controllers/Api/V1/Auth/GoogleAuthController.php) | **API đăng nhập bằng Google.** |
| `login()` | Đăng nhập hoặc tạo tài khoản bằng Google. |
| [**PasswordResetController**](../backend/app/Http/Controllers/Api/V1/Auth/PasswordResetController.php) | **API quên mật khẩu.** |
| `forgot()` | Gửi mật khẩu tạm qua email. |
| `reset()` | Đặt lại mật khẩu bằng đường dẫn. |
| [**CartController**](../backend/app/Http/Controllers/Api/V1/CartController.php) | **API giỏ hàng.** |
| `show()` | Xem giỏ hàng. |
| `store()` | Thêm sản phẩm vào giỏ. |
| `update()` | Đổi số lượng. |
| `destroy()` | Bỏ một món khỏi giỏ. |
| `clear()` | Xóa sạch giỏ hàng. |
| [**CheckoutController**](../backend/app/Http/Controllers/Api/V1/CheckoutController.php) | **API đặt hàng từ giỏ.** |
| `__invoke()` | Tạo đơn hàng. |
| [**ConversationController**](../backend/app/Http/Controllers/Api/V1/ConversationController.php) | **API tin nhắn.** |
| `index()` | Danh sách hội thoại. |
| `store()` | Mở hội thoại mới. |
| `messages()` | Các tin nhắn của hội thoại. |
| `send()` | Gửi tin nhắn. |
| `attachment()` | Xem ảnh hoặc video trong tin nhắn. |
| `read()` | Đánh dấu đã đọc. |
| [**FinanceController**](../backend/app/Http/Controllers/Api/V1/FinanceController.php) | **API hoa hồng, phí sàn và công nợ.** |
| `seller()` | Công nợ của gian hàng mình. |
| `feeQr()` | Mã QR chuyển khoản phí sàn. |
| `submitFeeClaim()` | Người bán báo đã chuyển khoản phí. |
| `feeClaimReceipt()` | Xem ảnh biên lai. |
| `admin()` | Doanh thu của sàn và công nợ các gian hàng. |
| `adminShop()` | Sổ công nợ của một gian hàng. |
| `adminPayment()` | Ghi nhận một khoản chuyển khoản. |
| `decideFeeClaim()` | Xác nhận hoặc từ chối báo chuyển khoản. |
| `ownShop()` | Gian hàng của người đang đăng nhập. |
| `position()` | Số dư, phí còn nợ và tiền sàn phải trả của gian hàng. |
| [**NotificationController**](../backend/app/Http/Controllers/Api/V1/NotificationController.php) | **API thông báo.** |
| `index()` | Danh sách thông báo. |
| `count()` | Số thông báo chưa đọc. |
| `read()` | Đánh dấu một thông báo đã đọc. |
| `readAll()` | Đánh dấu tất cả đã đọc. |
| [**OrderController**](../backend/app/Http/Controllers/Api/V1/OrderController.php) | **API đơn mua của người mua.** |
| `index()` | Danh sách đơn mua. |
| `show()` | Chi tiết đơn mua. |
| `payments()` | Các lượt thanh toán của đơn. |
| `cancel()` | Người mua hủy phần đơn của một gian hàng. |
| [**PriceOfferController**](../backend/app/Http/Controllers/Api/V1/PriceOfferController.php) | **API thương lượng giá.** |
| `show()` | Tình trạng thương lượng trên trang sản phẩm. |
| `store()` | Gửi đề nghị giá. |
| `index()` | Các thương lượng của người mua. |
| `sellerIndex()` | Các thương lượng của gian hàng. |
| `buyerAction()` | Thao tác của người mua. |
| `sellerAction()` | Thao tác của người bán. |
| `listing()` | Phần chung của danh sách thương lượng. |
| [**PriceSuggestionController**](../backend/app/Http/Controllers/Api/V1/PriceSuggestionController.php) | **API gợi ý giá cho tin đăng.** |
| `__invoke()` | Trả về khoảng giá gợi ý. |
| [**ProductImageController**](../backend/app/Http/Controllers/Api/V1/ProductImageController.php) | **API ảnh sản phẩm của người bán.** |
| `store()` | Tải ảnh lên. |
| `update()` | Đặt ảnh chính hoặc đổi vị trí. |
| `reorder()` | Sắp xếp lại ảnh. |
| `destroy()` | Xóa ảnh. |
| [**ProductVideoController**](../backend/app/Http/Controllers/Api/V1/ProductVideoController.php) | **API video sản phẩm.** |
| `discovery()` | Danh sách video trên trang khám phá. |
| `discoveryShow()` | Xem một video khám phá. |
| `publicIndex()` | Video công khai của một sản phẩm. |
| `index()` | Video của sản phẩm (phía người bán). |
| `store()` | Tải video lên. |
| `update()` | Sửa thông tin video. |
| `destroy()` | Xóa video. |
| `discoveryQuery()` | Câu truy vấn video công khai kèm thông tin sản phẩm. |
| `discoveryContext()` | Gắn phiên đấu giá đang giữ sản phẩm vào từng video. |
| [**ProfileController**](../backend/app/Http/Controllers/Api/V1/ProfileController.php) | **API hồ sơ cá nhân.** |
| `show()` | Xem hồ sơ. |
| `uploadAvatar()` | Đổi ảnh đại diện. |
| `removeAvatar()` | Gỡ ảnh đại diện. |
| `update()` | Sửa hồ sơ. |
| [**PublicCategoryController**](../backend/app/Http/Controllers/Api/V1/PublicCategoryController.php) | **API danh mục công khai.** |
| `index()` | Danh sách danh mục. |
| `show()` | Chi tiết danh mục. |
| [**PublicProductController**](../backend/app/Http/Controllers/Api/V1/PublicProductController.php) | **API sản phẩm công khai.** |
| `index()` | Tìm kiếm và lọc sản phẩm. |
| `show()` | Chi tiết sản phẩm. |
| `suggestions()` | Gợi ý khi gõ từ khóa. |
| [**PublicShopController**](../backend/app/Http/Controllers/Api/V1/PublicShopController.php) | **API gian hàng công khai.** |
| `index()` | Danh sách gian hàng. |
| `show()` | Chi tiết gian hàng. |
| [**RecommendationController**](../backend/app/Http/Controllers/Api/V1/RecommendationController.php) | **API gợi ý sản phẩm.** |
| `index()` | Gợi ý dành cho người xem. |
| `similar()` | Sản phẩm tương tự. |
| [**ReportController**](../backend/app/Http/Controllers/Api/V1/ReportController.php) | **API báo cáo vi phạm (người dùng và quản trị viên).** |
| `store()` | Gửi báo cáo. |
| `index()` | Danh sách báo cáo. |
| `show()` | Chi tiết báo cáo. |
| `updateStatus()` | Quản trị viên xử lý báo cáo. |
| [**ReturnController**](../backend/app/Http/Controllers/Api/V1/ReturnController.php) | **API trả hàng.** |
| `store()` | Người mua gửi yêu cầu trả hàng. |
| `buyerAction()` | Thao tác của người mua. |
| `sellerIndex()` | Yêu cầu trả hàng của gian hàng. |
| `sellerAction()` | Thao tác của người bán. |
| `adminIndex()` | Yêu cầu trả hàng của toàn sàn. |
| `adminAction()` | Thao tác của quản trị viên. |
| `evidence()` | Xem ảnh bằng chứng. |
| `act()` | Phần chung của ba loại thao tác trả hàng. |
| `page()` | Phần chung của danh sách trả hàng có phân trang. |
| [**ReviewController**](../backend/app/Http/Controllers/Api/V1/ReviewController.php) | **API đánh giá sản phẩm.** |
| `index()` | Đánh giá của một sản phẩm. |
| `eligibility()` | Các món người dùng được đánh giá. |
| `store()` | Viết đánh giá. |
| `update()` | Sửa đánh giá. |
| `attachVideo()` | Gắn video vào đánh giá. |
| `removeVideo()` | Gỡ video khỏi đánh giá. |
| [**SellerDashboardController**](../backend/app/Http/Controllers/Api/V1/SellerDashboardController.php) | **API thống kê của người bán.** |
| `show()` | Số liệu tổng quan. |
| `revenue()` | Doanh thu theo ngày hoặc tháng. |
| [**SellerInventoryController**](../backend/app/Http/Controllers/Api/V1/SellerInventoryController.php) | **API tồn kho của người bán.** |
| `index()` | Danh sách tồn kho. |
| `summary()` | Số việc cần làm. |
| [**SellerOrderController**](../backend/app/Http/Controllers/Api/V1/SellerOrderController.php) | **API đơn hàng của người bán.** |
| `index()` | Danh sách đơn của gian hàng. |
| `show()` | Chi tiết đơn. |
| `updateStatus()` | Chuyển trạng thái đơn. |
| [**SellerProductController**](../backend/app/Http/Controllers/Api/V1/SellerProductController.php) | **API tin đăng của người bán.** |
| `index()` | Danh sách tin. |
| `counts()` | Số tin theo từng tab. |
| `store()` | Tạo tin. |
| `show()` | Xem tin. |
| `update()` | Sửa tin. |
| `destroy()` | Xóa tin. |
| `submit()` | Đăng bán. |
| `hide()` | Ẩn tin. |
| `reopen()` | Xin mở lại tin bị gỡ. |
| `resource()` | Đọc lại sản phẩm kèm dữ liệu liên quan để trả về. |
| [**SellerShopController**](../backend/app/Http/Controllers/Api/V1/SellerShopController.php) | **API gian hàng của người bán.** |
| `show()` | Xem gian hàng của mình. |
| `store()` | Mở gian hàng. |
| `update()` | Sửa gian hàng. |
| `uploadLogo()` | Đổi logo. |
| `removeLogo()` | Gỡ logo. |
| `submit()` | Gửi duyệt lại. |
| [**ShopAppealController**](../backend/app/Http/Controllers/Api/V1/ShopAppealController.php) | **API kháng nghị gian hàng bị khóa.** |
| `sellerShow()` | Tình trạng và lịch sử kháng nghị. |
| `sellerStore()` | Gửi kháng nghị. |
| `adminIndex()` | Danh sách kháng nghị. |
| `adminDecide()` | Chấp nhận hoặc từ chối. |
| [**ShopReviewController**](../backend/app/Http/Controllers/Api/V1/ShopReviewController.php) | **API đánh giá gian hàng.** |
| `index()` | Đánh giá của một gian hàng. |
| `mine()` | Đánh giá của tôi và số đơn còn đánh giá được. |
| `store()` | Viết đánh giá. |
| `update()` | Sửa đánh giá. |
| [**VideoCommentController**](../backend/app/Http/Controllers/Api/V1/VideoCommentController.php) | **API bình luận video.** |
| `index()` | Danh sách bình luận. |
| `store()` | Viết bình luận. |
| `update()` | Ẩn bình luận. |
| [**VoucherController**](../backend/app/Http/Controllers/Api/V1/VoucherController.php) | **API mã giảm giá (người bán và quản trị viên).** |
| `preview()` | Xem trước giá sau khi áp mã. |
| `sellerIndex()` | Voucher của gian hàng. |
| `sellerStore()` | Tạo voucher của gian hàng. |
| `sellerUpdate()` | Sửa voucher của gian hàng. |
| `sellerDestroy()` | Ngừng voucher của gian hàng. |
| `adminIndex()` | Danh sách voucher cho quản trị viên. |
| `adminStore()` | Tạo voucher của sàn. |
| `adminUpdate()` | Sửa voucher của sàn. |
| `adminDestroy()` | Ngừng voucher của sàn. |
| `shop()` | Gian hàng của người đang đăng nhập. |
| `own()` | Voucher thuộc gian hàng của người đang đăng nhập. |
| [**VoucherMissionController**](../backend/app/Http/Controllers/Api/V1/VoucherMissionController.php) | **API nhiệm vụ nhận voucher.** |
| `sellerIndex()` | Nhiệm vụ của gian hàng. |
| `sellerStore()` | Tạo nhiệm vụ của gian hàng. |
| `sellerStatus()` | Bật hoặc tắt nhiệm vụ của gian hàng. |
| `adminIndex()` | Nhiệm vụ của sàn. |
| `adminStore()` | Tạo nhiệm vụ của sàn. |
| `adminStatus()` | Bật hoặc tắt nhiệm vụ của sàn. |
| `shop()` | Gian hàng của người đang đăng nhập. |
| [**VoucherWalletController**](../backend/app/Http/Controllers/Api/V1/VoucherWalletController.php) | **API kho voucher của người mua.** |
| `index()` | Các voucher trong kho. |
| `save()` | Lưu voucher. |
| `options()` | Voucher có thể chọn khi đặt hàng. |
| `shopVouchers()` | Voucher công khai của gian hàng. |
| [**WishlistController**](../backend/app/Http/Controllers/Api/V1/WishlistController.php) | **API sản phẩm yêu thích.** |
| `index()` | Danh sách yêu thích. |
| `store()` | Thêm vào yêu thích. |
| `destroy()` | Bỏ yêu thích. |
| [**ZaloPayController**](../backend/app/Http/Controllers/Api/V1/ZaloPayController.php) | **API thanh toán ZaloPay.** |
| `retry()` | Thanh toán lại. |
| `sync()` | Hỏi lại trạng thái thanh toán. |
| `callback()` | Nhận kết quả ZaloPay gửi về. |
| [**Controller**](../backend/app/Http/Controllers/Controller.php) | **Lớp cha của mọi controller.** |

## Backend: Model (bảng dữ liệu)

| Tên | Nghĩa |
| --- | --- |
| [**Address**](../backend/app/Models/Address.php) | **Địa chỉ giao hàng của người dùng.** |
| [**AdvisorCatalogDocument**](../backend/app/Models/AdvisorCatalogDocument.php) | **Tin đang bán hoặc phiên đấu giá trong chỉ mục của chatbot.** |
| `vector()` | Giải nén vector đã lưu. |
| [**AdvisorDocument**](../backend/app/Models/AdvisorDocument.php) | **Món đã bán trong chỉ mục của chatbot.** |
| `pack()` | Nén vector để lưu vào DB. |
| `vector()` | Giải nén vector đã lưu. |
| [**Auction**](../backend/app/Models/Auction.php) | **Phiên đấu giá.** |
| `settlementState()` | Tình trạng chốt phiên đã kết thúc (chờ thanh toán, đã tạo đơn, hết hạn…). |
| [**AuctionWatcher**](../backend/app/Models/AuctionWatcher.php) | **Người theo dõi một phiên đấu giá.** |
| [**AuditLog**](../backend/app/Models/AuditLog.php) | **Nhật ký thao tác.** |
| [**Bid**](../backend/app/Models/Bid.php) | **Lượt trả giá.** |
| [**Cart**](../backend/app/Models/Cart.php) | **Giỏ hàng.** |
| [**CartItem**](../backend/app/Models/CartItem.php) | **Một món trong giỏ hàng.** |
| [**Category**](../backend/app/Models/Category.php) | **Danh mục sản phẩm.** |
| [**Conversation**](../backend/app/Models/Conversation.php) | **Hội thoại giữa người mua và người bán.** |
| [**ConversationParticipant**](../backend/app/Models/ConversationParticipant.php) | **Người tham gia hội thoại và vị trí đã đọc.** |
| [**FeePaymentClaim**](../backend/app/Models/FeePaymentClaim.php) | **Báo đã chuyển khoản phí sàn của người bán.** |
| [**Message**](../backend/app/Models/Message.php) | **Tin nhắn.** |
| [**MessageAttachment**](../backend/app/Models/MessageAttachment.php) | **Ảnh hoặc video đính kèm tin nhắn.** |
| [**Order**](../backend/app/Models/Order.php) | **Đơn hàng của người mua (có thể gồm nhiều gian hàng).** |
| [**OrderItem**](../backend/app/Models/OrderItem.php) | **Một món trong đơn hàng.** |
| [**Payment**](../backend/app/Models/Payment.php) | **Một lượt thanh toán của đơn hàng.** |
| `awaitsReconciliation()` | Khoản tiền còn chờ quản trị viên đối soát hay không. |
| [**PriceOffer**](../backend/app/Models/PriceOffer.php) | **Một cuộc thương lượng giá.** |
| `scopeLive()` | Chỉ lấy thương lượng còn mở và chưa quá hạn. |
| `scopeHolding()` | Chỉ lấy thương lượng đang giữ hàng cho người mua. |
| `isLive()` | Thương lượng còn mở và chưa quá hạn hay không. |
| [**Product**](../backend/app/Models/Product.php) | **Sản phẩm (tin đăng bán).** |
| [**ProductImage**](../backend/app/Models/ProductImage.php) | **Ảnh sản phẩm.** |
| [**ProductVideo**](../backend/app/Models/ProductVideo.php) | **Video sản phẩm.** |
| [**ProductView**](../backend/app/Models/ProductView.php) | **Lượt xem sản phẩm, dùng để gợi ý.** |
| [**Report**](../backend/app/Models/Report.php) | **Báo cáo vi phạm.** |
| [**ReturnRequest**](../backend/app/Models/ReturnRequest.php) | **Yêu cầu trả hàng.** |
| [**Review**](../backend/app/Models/Review.php) | **Đánh giá sản phẩm.** |
| [**SearchLog**](../backend/app/Models/SearchLog.php) | **Từ khóa đã tìm, dùng để gợi ý.** |
| [**SellerLedgerEntry**](../backend/app/Models/SellerLedgerEntry.php) | **Một dòng sổ công nợ giữa sàn và gian hàng.** |
| [**Shop**](../backend/app/Models/Shop.php) | **Gian hàng.** |
| `logoUrl()` | Đường dẫn công khai của logo. |
| `activeVouchers()` | Các voucher của gian hàng đang dùng được. |
| [**ShopAppeal**](../backend/app/Models/ShopAppeal.php) | **Kháng nghị mở lại gian hàng.** |
| [**ShopOrder**](../backend/app/Models/ShopOrder.php) | **Phần đơn hàng thuộc một gian hàng.** |
| [**ShopReview**](../backend/app/Models/ShopReview.php) | **Đánh giá gian hàng.** |
| [**User**](../backend/app/Models/User.php) | **Người dùng (người mua, người bán hoặc quản trị viên).** |
| `requiresEmailVerification()` | Có phải xác minh email trước khi đăng nhập hay không. |
| [**UserVoucher**](../backend/app/Models/UserVoucher.php) | **Voucher trong kho của người mua.** |
| [**VideoComment**](../backend/app/Models/VideoComment.php) | **Bình luận video.** |
| [**Voucher**](../backend/app/Models/Voucher.php) | **Mã giảm giá.** |
| [**VoucherMission**](../backend/app/Models/VoucherMission.php) | **Nhiệm vụ mua hàng nhận voucher.** |
| [**VoucherRedemption**](../backend/app/Models/VoucherRedemption.php) | **Một lần dùng voucher cho đơn hàng.** |
| [**Wishlist**](../backend/app/Models/Wishlist.php) | **Sản phẩm yêu thích.** |

## Backend: Enum (trạng thái, loại)

| Tên | Nghĩa |
| --- | --- |
| [**AuctionStatus**](../backend/app/Enums/AuctionStatus.php) | **Trạng thái phiên đấu giá: sắp diễn ra, đang diễn ra, đã kết thúc, đã hủy.** |
| [**CategoryStatus**](../backend/app/Enums/CategoryStatus.php) | **Trạng thái danh mục: hoạt động, ngừng hoạt động.** |
| [**OrderStatus**](../backend/app/Enums/OrderStatus.php) | **Trạng thái chung của đơn: chờ xử lý, đang xử lý, hoàn thành, hoàn thành một phần, đã hủy.** |
| [**PaymentMethod**](../backend/app/Enums/PaymentMethod.php) | **Phương thức thanh toán: COD, ZaloPay, VNPay.** |
| [**PaymentStatus**](../backend/app/Enums/PaymentStatus.php) | **Trạng thái thanh toán: chờ, đã trả, thất bại, đã hủy, đã hoàn tiền.** |
| [**PriceOfferStatus**](../backend/app/Enums/PriceOfferStatus.php) | **Trạng thái thương lượng: chờ trả lời, người bán đưa giá khác, đã chốt, từ chối, hủy, hết hạn, đã đặt hàng.** |
| `openValues()` | Các trạng thái còn đang thương lượng. |
| `open()` | Thương lượng còn mở hay không. |
| [**ProductCondition**](../backend/app/Enums/ProductCondition.php) | **Tình trạng món đồ: như mới, tốt, đã dùng nhiều, cần sửa chữa.** |
| [**ProductStatus**](../backend/app/Enums/ProductStatus.php) | **Trạng thái tin: nháp, chờ duyệt, đang bán, đã bán, đã ẩn, bị từ chối.** |
| [**ProductVideoStatus**](../backend/app/Enums/ProductVideoStatus.php) | **Trạng thái video: đang xử lý, sẵn sàng, đã ẩn, lỗi.** |
| [**ReportReason**](../backend/app/Enums/ReportReason.php) | **Lý do báo cáo vi phạm.** |
| `label()` | Tên tiếng Việt của lý do. |
| [**ReportStatus**](../backend/app/Enums/ReportStatus.php) | **Trạng thái báo cáo: chờ xử lý, đang xem xét, đã xử lý, không vi phạm.** |
| `label()` | Tên tiếng Việt của trạng thái. |
| [**ReportTargetType**](../backend/app/Enums/ReportTargetType.php) | **Loại nội dung bị báo cáo: sản phẩm, gian hàng, bình luận video.** |
| `label()` | Tên tiếng Việt của loại nội dung. |
| [**ReturnReason**](../backend/app/Enums/ReturnReason.php) | **Lý do trả hàng.** |
| `sellerFault()` | Lý do thuộc lỗi người bán hay không (người mua không mất phí). |
| [**ReturnStatus**](../backend/app/Enums/ReturnStatus.php) | **Trạng thái trả hàng: đã yêu cầu, chấp nhận, từ chối, khiếu nại, đang gửi về, đã nhận, đã hoàn tiền, đã hủy.** |
| `open()` | Yêu cầu còn cần xử lý hay không. |
| [**ReviewStatus**](../backend/app/Enums/ReviewStatus.php) | **Trạng thái đánh giá: đang hiện, đã ẩn.** |
| [**ShopAppealStatus**](../backend/app/Enums/ShopAppealStatus.php) | **Trạng thái kháng nghị: chờ, chấp nhận, từ chối.** |
| [**ShopOrderStatus**](../backend/app/Enums/ShopOrderStatus.php) | **Trạng thái phần đơn: chờ, đã xác nhận, đang chuẩn bị, đang giao, hoàn thành, đã hủy.** |
| [**ShopStatus**](../backend/app/Enums/ShopStatus.php) | **Trạng thái gian hàng: chờ duyệt, hoạt động, bị khóa, bị từ chối.** |
| [**UserRole**](../backend/app/Enums/UserRole.php) | **Vai trò: người dùng, quản trị viên.** |
| [**UserStatus**](../backend/app/Enums/UserStatus.php) | **Trạng thái tài khoản: hoạt động, bị khóa.** |
| [**VideoCommentStatus**](../backend/app/Enums/VideoCommentStatus.php) | **Trạng thái bình luận: đang hiện, đã ẩn.** |

## Backend: Policy (phân quyền)

| Tên | Nghĩa |
| --- | --- |
| [**AddressPolicy**](../backend/app/Policies/AddressPolicy.php) | **Quyền với địa chỉ: chỉ chủ địa chỉ.** |
| [**AuctionPolicy**](../backend/app/Policies/AuctionPolicy.php) | **Quyền với phiên đấu giá: người bán quản lý, người khác trả giá, người thắng đặt hàng.** |
| [**CartItemPolicy**](../backend/app/Policies/CartItemPolicy.php) | **Quyền với món trong giỏ: chỉ chủ giỏ hàng.** |
| [**CategoryPolicy**](../backend/app/Policies/CategoryPolicy.php) | **Quyền với danh mục: chỉ quản trị viên.** |
| [**ConversationPolicy**](../backend/app/Policies/ConversationPolicy.php) | **Quyền với hội thoại: chỉ người tham gia.** |
| [**OrderPolicy**](../backend/app/Policies/OrderPolicy.php) | **Quyền với đơn hàng: người mua, và quản trị viên được xem.** |
| [**PaymentPolicy**](../backend/app/Policies/PaymentPolicy.php) | **Quyền với thanh toán: quản trị viên, trừ đơn của chính mình.** |
| [**ProductImagePolicy**](../backend/app/Policies/ProductImagePolicy.php) | **Quyền với ảnh: người được sửa sản phẩm.** |
| [**ProductPolicy**](../backend/app/Policies/ProductPolicy.php) | **Quyền với tin đăng: chủ gian hàng quản lý, quản trị viên duyệt.** |
| [**ProductVideoPolicy**](../backend/app/Policies/ProductVideoPolicy.php) | **Quyền với video: người được sửa sản phẩm.** |
| [**ReportPolicy**](../backend/app/Policies/ReportPolicy.php) | **Quyền với báo cáo: người gửi được xem, quản trị viên xử lý.** |
| [**ReviewPolicy**](../backend/app/Policies/ReviewPolicy.php) | **Quyền với đánh giá: người đã mua viết và sửa, quản trị viên ẩn hoặc hiện.** |
| [**ShopOrderPolicy**](../backend/app/Policies/ShopOrderPolicy.php) | **Quyền với phần đơn: người bán xử lý, người mua hủy.** |
| [**ShopPolicy**](../backend/app/Policies/ShopPolicy.php) | **Quyền với gian hàng: chủ gian hàng quản lý, quản trị viên duyệt.** |
| [**UserPolicy**](../backend/app/Policies/UserPolicy.php) | **Quyền quản trị người dùng: chỉ quản trị viên, không tự khóa mình.** |
| [**VideoCommentPolicy**](../backend/app/Policies/VideoCommentPolicy.php) | **Quyền với bình luận: ai đăng nhập cũng viết được; tác giả, chủ gian hàng và quản trị viên được ẩn.** |
| [**VoucherPolicy**](../backend/app/Policies/VoucherPolicy.php) | **Quyền với voucher: người bán với voucher gian hàng, quản trị viên với voucher sàn.** |

## Backend: Event (sự kiện realtime)

| Tên | Nghĩa |
| --- | --- |
| [**AuctionBidPlaced**](../backend/app/Events/AuctionBidPlaced.php) | **Sự kiện: có lượt trả giá mới.** |
| [**AuctionBroadcastEvent**](../backend/app/Events/AuctionBroadcastEvent.php) | **Lớp cha của các sự kiện đấu giá phát realtime.** |
| [**AuctionOutbid**](../backend/app/Events/AuctionOutbid.php) | **Sự kiện: người dùng vừa bị trả giá cao hơn.** |
| [**AuctionStatusChanged**](../backend/app/Events/AuctionStatusChanged.php) | **Sự kiện: phiên đấu giá đổi trạng thái.** |
| [**ConversationRead**](../backend/app/Events/ConversationRead.php) | **Sự kiện: hội thoại đã được đọc.** |
| [**MessageSent**](../backend/app/Events/MessageSent.php) | **Sự kiện: có tin nhắn mới.** |
| [**MessagingBroadcastEvent**](../backend/app/Events/MessagingBroadcastEvent.php) | **Lớp cha của các sự kiện tin nhắn phát realtime.** |
| [**NotificationCreated**](../backend/app/Events/NotificationCreated.php) | **Sự kiện: có thông báo mới.** |
| [**VideoCommentBroadcastEvent**](../backend/app/Events/VideoCommentBroadcastEvent.php) | **Lớp cha của các sự kiện bình luận video phát realtime.** |
| [**VideoCommentCreated**](../backend/app/Events/VideoCommentCreated.php) | **Sự kiện: có bình luận video mới.** |
| [**VideoCommentHidden**](../backend/app/Events/VideoCommentHidden.php) | **Sự kiện: bình luận video bị ẩn.** |

## Backend: Command (lệnh chạy định kỳ)

| Tên | Nghĩa |
| --- | --- |
| [**AwardVoucherMissions**](../backend/app/Console/Commands/AwardVoucherMissions.php) | **Lệnh định kỳ: tặng voucher cho người hoàn thành nhiệm vụ.** |
| [**EnforcePlatformFees**](../backend/app/Console/Commands/EnforcePlatformFees.php) | **Lệnh định kỳ: nhắc phí sàn và khóa gian hàng quá hạn.** |
| [**ExpirePriceOffers**](../backend/app/Console/Commands/ExpirePriceOffers.php) | **Lệnh định kỳ: đóng các thương lượng giá quá hạn.** |
| [**IndexAdvisorDocuments**](../backend/app/Console/Commands/IndexAdvisorDocuments.php) | **Lệnh định kỳ: cập nhật chỉ mục tìm kiếm của chatbot.** |
| [**ReconcileZaloPay**](../backend/app/Console/Commands/ReconcileZaloPay.php) | **Lệnh định kỳ: hỏi lại ZaloPay các giao dịch chưa rõ kết quả.** |
| [**RemindAuctionWatchers**](../backend/app/Console/Commands/RemindAuctionWatchers.php) | **Lệnh định kỳ: nhắc người theo dõi phiên đấu giá.** |
| [**SettleCommissions**](../backend/app/Console/Commands/SettleCommissions.php) | **Lệnh định kỳ: chốt hoa hồng các đơn đã qua hạn trả hàng.** |
| [**SyncAuctions**](../backend/app/Console/Commands/SyncAuctions.php) | **Lệnh định kỳ: bắt đầu và kết thúc phiên đấu giá đúng giờ.** |

## Backend: Middleware (lớp chặn yêu cầu)

| Tên | Nghĩa |
| --- | --- |
| [**EnsureActiveAccount**](../backend/app/Http/Middleware/EnsureActiveAccount.php) | **Chặn tài khoản không còn hoạt động.** |
| [**EnsureAdmin**](../backend/app/Http/Middleware/EnsureAdmin.php) | **Chỉ cho quản trị viên đi qua.** |
| [**EnsureSpaSession**](../backend/app/Http/Middleware/EnsureSpaSession.php) | **Chỉ nhận yêu cầu từ phiên đăng nhập của trang web.** |
| [**ValidateBroadcastSubscription**](../backend/app/Http/Middleware/ValidateBroadcastSubscription.php) | **Kiểm tra yêu cầu đăng ký kênh realtime riêng tư.** |

## Backend: Request (kiểm tra dữ liệu gửi lên)

| Tên | Nghĩa |
| --- | --- |
| [**ChangePasswordRequest**](../backend/app/Http/Requests/Auth/ChangePasswordRequest.php) | **Kiểm tra dữ liệu đổi mật khẩu.** |
| [**ForgotPasswordRequest**](../backend/app/Http/Requests/Auth/ForgotPasswordRequest.php) | **Kiểm tra dữ liệu quên mật khẩu.** |
| [**GoogleLoginRequest**](../backend/app/Http/Requests/Auth/GoogleLoginRequest.php) | **Kiểm tra dữ liệu đăng nhập Google.** |
| [**LoginRequest**](../backend/app/Http/Requests/Auth/LoginRequest.php) | **Kiểm tra dữ liệu đăng nhập.** |
| [**RegisterRequest**](../backend/app/Http/Requests/Auth/RegisterRequest.php) | **Kiểm tra dữ liệu đăng ký.** |
| [**ResetPasswordRequest**](../backend/app/Http/Requests/Auth/ResetPasswordRequest.php) | **Kiểm tra dữ liệu đặt lại mật khẩu.** |
| [**VerifyEmailCodeRequest**](../backend/app/Http/Requests/Auth/VerifyEmailCodeRequest.php) | **Kiểm tra mã xác minh email.** |
| [**AcceptAuctionBidRequest**](../backend/app/Http/Requests/Domain/AcceptAuctionBidRequest.php) | **Kiểm tra dữ liệu "Bán ngay" của người bán.** |
| [**AddressListRequest**](../backend/app/Http/Requests/Domain/AddressListRequest.php) | **Kiểm tra tham số danh sách địa chỉ.** |
| [**AdminAuctionListRequest**](../backend/app/Http/Requests/Domain/AdminAuctionListRequest.php) | **Kiểm tra bộ lọc phiên đấu giá (quản trị).** |
| [**AdminCancelAuctionRequest**](../backend/app/Http/Requests/Domain/AdminCancelAuctionRequest.php) | **Kiểm tra dữ liệu quản trị viên hủy phiên.** |
| [**AdminOrderListRequest**](../backend/app/Http/Requests/Domain/AdminOrderListRequest.php) | **Kiểm tra bộ lọc đơn hàng (quản trị).** |
| [**AdminPaymentListRequest**](../backend/app/Http/Requests/Domain/AdminPaymentListRequest.php) | **Kiểm tra bộ lọc thanh toán (quản trị).** |
| [**AdminProductListRequest**](../backend/app/Http/Requests/Domain/AdminProductListRequest.php) | **Kiểm tra bộ lọc tin đăng (quản trị).** |
| [**AdminReviewListRequest**](../backend/app/Http/Requests/Domain/AdminReviewListRequest.php) | **Kiểm tra bộ lọc đánh giá (quản trị).** |
| [**AdminUserListRequest**](../backend/app/Http/Requests/Domain/AdminUserListRequest.php) | **Kiểm tra bộ lọc người dùng (quản trị).** |
| [**AdvisorChatRequest**](../backend/app/Http/Requests/Domain/AdvisorChatRequest.php) | **Kiểm tra câu hỏi gửi chatbot.** |
| [**AuctionCheckoutRequest**](../backend/app/Http/Requests/Domain/AuctionCheckoutRequest.php) | **Kiểm tra dữ liệu đặt hàng của người thắng đấu giá.** |
| [**AuctionListRequest**](../backend/app/Http/Requests/Domain/AuctionListRequest.php) | **Kiểm tra bộ lọc phiên đấu giá.** |
| [**CancelShopOrderRequest**](../backend/app/Http/Requests/Domain/CancelShopOrderRequest.php) | **Kiểm tra dữ liệu người mua hủy đơn.** |
| [**CategoryListRequest**](../backend/app/Http/Requests/Domain/CategoryListRequest.php) | **Kiểm tra tham số danh sách danh mục.** |
| [**CheckoutPreviewRequest**](../backend/app/Http/Requests/Domain/CheckoutPreviewRequest.php) | **Kiểm tra dữ liệu xem trước giá.** |
| [**CheckoutRequest**](../backend/app/Http/Requests/Domain/CheckoutRequest.php) | **Kiểm tra dữ liệu đặt hàng.** |
| [**ConversationListRequest**](../backend/app/Http/Requests/Domain/ConversationListRequest.php) | **Kiểm tra tham số danh sách hội thoại.** |
| [**DecideShopAppealRequest**](../backend/app/Http/Requests/Domain/DecideShopAppealRequest.php) | **Kiểm tra quyết định về kháng nghị.** |
| [**DomainRequest**](../backend/app/Http/Requests/Domain/DomainRequest.php) | **Lớp cha của các request nghiệp vụ; từ chối trường không khai báo.** |
| [**FeeClaimActionRequest**](../backend/app/Http/Requests/Domain/FeeClaimActionRequest.php) | **Kiểm tra quyết định về báo chuyển khoản phí.** |
| [**FeeClaimRequest**](../backend/app/Http/Requests/Domain/FeeClaimRequest.php) | **Kiểm tra báo chuyển khoản phí của người bán.** |
| [**FinanceMonthRequest**](../backend/app/Http/Requests/Domain/FinanceMonthRequest.php) | **Kiểm tra tháng cần xem doanh thu sàn.** |
| [**HideVideoCommentRequest**](../backend/app/Http/Requests/Domain/HideVideoCommentRequest.php) | **Kiểm tra dữ liệu ẩn bình luận.** |
| [**LedgerPaymentRequest**](../backend/app/Http/Requests/Domain/LedgerPaymentRequest.php) | **Kiểm tra khoản chuyển khoản cần ghi nhận.** |
| [**ListVideoCommentsRequest**](../backend/app/Http/Requests/Domain/ListVideoCommentsRequest.php) | **Kiểm tra tham số danh sách bình luận.** |
| [**MessageListRequest**](../backend/app/Http/Requests/Domain/MessageListRequest.php) | **Kiểm tra tham số danh sách tin nhắn.** |
| [**ModerateProductRequest**](../backend/app/Http/Requests/Domain/ModerateProductRequest.php) | **Kiểm tra quyết định duyệt tin.** |
| [**ModerateReportRequest**](../backend/app/Http/Requests/Domain/ModerateReportRequest.php) | **Kiểm tra dữ liệu xử lý báo cáo.** |
| [**ModerateReviewRequest**](../backend/app/Http/Requests/Domain/ModerateReviewRequest.php) | **Kiểm tra quyết định ẩn hoặc hiện đánh giá.** |
| [**ModerateShopRequest**](../backend/app/Http/Requests/Domain/ModerateShopRequest.php) | **Kiểm tra quyết định về gian hàng.** |
| [**ModerateUserRequest**](../backend/app/Http/Requests/Domain/ModerateUserRequest.php) | **Kiểm tra quyết định khóa hoặc mở khóa tài khoản.** |
| [**NotificationListRequest**](../backend/app/Http/Requests/Domain/NotificationListRequest.php) | **Kiểm tra tham số danh sách thông báo.** |
| [**OrderListRequest**](../backend/app/Http/Requests/Domain/OrderListRequest.php) | **Kiểm tra bộ lọc đơn mua.** |
| [**PriceOfferActionRequest**](../backend/app/Http/Requests/Domain/PriceOfferActionRequest.php) | **Kiểm tra một bước thương lượng giá.** |
| [**PriceOfferListRequest**](../backend/app/Http/Requests/Domain/PriceOfferListRequest.php) | **Kiểm tra tham số danh sách thương lượng.** |
| [**PriceOfferRequest**](../backend/app/Http/Requests/Domain/PriceOfferRequest.php) | **Kiểm tra đề nghị giá đầu tiên của người mua.** |
| [**PriceSuggestionRequest**](../backend/app/Http/Requests/Domain/PriceSuggestionRequest.php) | **Kiểm tra dữ liệu xin gợi ý giá.** |
| [**ProductSuggestionsRequest**](../backend/app/Http/Requests/Domain/ProductSuggestionsRequest.php) | **Kiểm tra từ khóa gợi ý tìm kiếm.** |
| [**PublicProductListRequest**](../backend/app/Http/Requests/Domain/PublicProductListRequest.php) | **Kiểm tra bộ lọc sản phẩm công khai.** |
| [**ReadConversationRequest**](../backend/app/Http/Requests/Domain/ReadConversationRequest.php) | **Kiểm tra dữ liệu đánh dấu đã đọc tin nhắn.** |
| [**ReasonRequest**](../backend/app/Http/Requests/Domain/ReasonRequest.php) | **Kiểm tra lý do (dùng khi xóa danh mục).** |
| [**RecommendationListRequest**](../backend/app/Http/Requests/Domain/RecommendationListRequest.php) | **Kiểm tra tham số gợi ý sản phẩm.** |
| [**ReorderProductImagesRequest**](../backend/app/Http/Requests/Domain/ReorderProductImagesRequest.php) | **Kiểm tra thứ tự ảnh mới.** |
| [**ReportListRequest**](../backend/app/Http/Requests/Domain/ReportListRequest.php) | **Kiểm tra bộ lọc báo cáo.** |
| [**ResolveReconciliationRequest**](../backend/app/Http/Requests/Domain/ResolveReconciliationRequest.php) | **Kiểm tra kết quả đối soát.** |
| [**RetryZaloPayRequest**](../backend/app/Http/Requests/Domain/RetryZaloPayRequest.php) | **Kiểm tra dữ liệu thanh toán lại.** |
| [**ReturnActionRequest**](../backend/app/Http/Requests/Domain/ReturnActionRequest.php) | **Kiểm tra một bước xử lý trả hàng.** |
| [**ReturnListRequest**](../backend/app/Http/Requests/Domain/ReturnListRequest.php) | **Kiểm tra bộ lọc yêu cầu trả hàng.** |
| [**ReviewListRequest**](../backend/app/Http/Requests/Domain/ReviewListRequest.php) | **Kiểm tra tham số danh sách đánh giá.** |
| [**SaveShopReviewRequest**](../backend/app/Http/Requests/Domain/SaveShopReviewRequest.php) | **Kiểm tra đánh giá gian hàng.** |
| [**SellerDashboardRequest**](../backend/app/Http/Requests/Domain/SellerDashboardRequest.php) | **Kiểm tra khoảng ngày thống kê.** |
| [**SellerInventoryRequest**](../backend/app/Http/Requests/Domain/SellerInventoryRequest.php) | **Kiểm tra bộ lọc tồn kho.** |
| [**SellerOrderListRequest**](../backend/app/Http/Requests/Domain/SellerOrderListRequest.php) | **Kiểm tra bộ lọc đơn của người bán.** |
| [**SellerProductListRequest**](../backend/app/Http/Requests/Domain/SellerProductListRequest.php) | **Kiểm tra bộ lọc tin của người bán.** |
| [**SellerRevenueRequest**](../backend/app/Http/Requests/Domain/SellerRevenueRequest.php) | **Kiểm tra khoảng ngày và cách gộp doanh thu.** |
| [**SendMessageRequest**](../backend/app/Http/Requests/Domain/SendMessageRequest.php) | **Kiểm tra tin nhắn và tệp đính kèm.** |
| [**ShopAppealListRequest**](../backend/app/Http/Requests/Domain/ShopAppealListRequest.php) | **Kiểm tra bộ lọc kháng nghị.** |
| [**ShopListRequest**](../backend/app/Http/Requests/Domain/ShopListRequest.php) | **Kiểm tra bộ lọc gian hàng.** |
| [**StartConversationRequest**](../backend/app/Http/Requests/Domain/StartConversationRequest.php) | **Kiểm tra dữ liệu mở hội thoại.** |
| [**StoreAddressRequest**](../backend/app/Http/Requests/Domain/StoreAddressRequest.php) | **Kiểm tra địa chỉ mới.** |
| [**StoreAuctionRequest**](../backend/app/Http/Requests/Domain/StoreAuctionRequest.php) | **Kiểm tra phiên đấu giá mới.** |
| [**StoreBidRequest**](../backend/app/Http/Requests/Domain/StoreBidRequest.php) | **Kiểm tra lượt trả giá.** |
| [**StoreCartItemRequest**](../backend/app/Http/Requests/Domain/StoreCartItemRequest.php) | **Kiểm tra món thêm vào giỏ.** |
| [**StoreCategoryRequest**](../backend/app/Http/Requests/Domain/StoreCategoryRequest.php) | **Kiểm tra danh mục mới.** |
| [**StoreProductRequest**](../backend/app/Http/Requests/Domain/StoreProductRequest.php) | **Kiểm tra tin đăng mới.** |
| [**StoreReportRequest**](../backend/app/Http/Requests/Domain/StoreReportRequest.php) | **Kiểm tra báo cáo vi phạm mới.** |
| [**StoreReturnRequest**](../backend/app/Http/Requests/Domain/StoreReturnRequest.php) | **Kiểm tra yêu cầu trả hàng mới.** |
| [**StoreReviewRequest**](../backend/app/Http/Requests/Domain/StoreReviewRequest.php) | **Kiểm tra đánh giá mới.** |
| [**StoreShopAppealRequest**](../backend/app/Http/Requests/Domain/StoreShopAppealRequest.php) | **Kiểm tra kháng nghị mới.** |
| [**StoreShopRequest**](../backend/app/Http/Requests/Domain/StoreShopRequest.php) | **Kiểm tra gian hàng mới.** |
| [**StoreVideoCommentRequest**](../backend/app/Http/Requests/Domain/StoreVideoCommentRequest.php) | **Kiểm tra bình luận mới.** |
| [**UpdateAddressRequest**](../backend/app/Http/Requests/Domain/UpdateAddressRequest.php) | **Kiểm tra dữ liệu sửa địa chỉ.** |
| [**UpdateCartItemRequest**](../backend/app/Http/Requests/Domain/UpdateCartItemRequest.php) | **Kiểm tra số lượng mới trong giỏ.** |
| [**UpdateCategoryRequest**](../backend/app/Http/Requests/Domain/UpdateCategoryRequest.php) | **Kiểm tra dữ liệu sửa danh mục.** |
| [**UpdateProductImageRequest**](../backend/app/Http/Requests/Domain/UpdateProductImageRequest.php) | **Kiểm tra dữ liệu đặt ảnh chính hoặc đổi vị trí.** |
| [**UpdateProductRequest**](../backend/app/Http/Requests/Domain/UpdateProductRequest.php) | **Kiểm tra dữ liệu sửa tin.** |
| [**UpdateProductVideoRequest**](../backend/app/Http/Requests/Domain/UpdateProductVideoRequest.php) | **Kiểm tra dữ liệu sửa video.** |
| [**UpdateProfileRequest**](../backend/app/Http/Requests/Domain/UpdateProfileRequest.php) | **Kiểm tra dữ liệu sửa hồ sơ.** |
| [**UpdateReviewRequest**](../backend/app/Http/Requests/Domain/UpdateReviewRequest.php) | **Kiểm tra dữ liệu sửa đánh giá.** |
| [**UpdateShopOrderRequest**](../backend/app/Http/Requests/Domain/UpdateShopOrderRequest.php) | **Kiểm tra dữ liệu người bán chuyển trạng thái đơn.** |
| [**UpdateShopRequest**](../backend/app/Http/Requests/Domain/UpdateShopRequest.php) | **Kiểm tra dữ liệu sửa gian hàng.** |
| [**UploadAvatarRequest**](../backend/app/Http/Requests/Domain/UploadAvatarRequest.php) | **Kiểm tra ảnh đại diện hoặc logo tải lên.** |
| [**UploadProductImagesRequest**](../backend/app/Http/Requests/Domain/UploadProductImagesRequest.php) | **Kiểm tra ảnh sản phẩm tải lên.** |
| [**UploadProductVideoRequest**](../backend/app/Http/Requests/Domain/UploadProductVideoRequest.php) | **Kiểm tra video sản phẩm tải lên.** |
| [**UploadReviewVideoRequest**](../backend/app/Http/Requests/Domain/UploadReviewVideoRequest.php) | **Kiểm tra video đánh giá tải lên.** |
| [**VideoDiscoveryRequest**](../backend/app/Http/Requests/Domain/VideoDiscoveryRequest.php) | **Kiểm tra tham số danh sách video khám phá.** |
| [**VoucherListRequest**](../backend/app/Http/Requests/Domain/VoucherListRequest.php) | **Kiểm tra bộ lọc voucher.** |
| [**VoucherMissionRequest**](../backend/app/Http/Requests/Domain/VoucherMissionRequest.php) | **Kiểm tra nhiệm vụ mới.** |
| [**VoucherMissionStatusRequest**](../backend/app/Http/Requests/Domain/VoucherMissionStatusRequest.php) | **Kiểm tra dữ liệu bật hoặc tắt nhiệm vụ.** |
| [**VoucherOptionsRequest**](../backend/app/Http/Requests/Domain/VoucherOptionsRequest.php) | **Kiểm tra các món trong giỏ cần tìm voucher.** |
| [**VoucherRequest**](../backend/app/Http/Requests/Domain/VoucherRequest.php) | **Kiểm tra dữ liệu tạo và sửa voucher.** |
| [**WishlistListRequest**](../backend/app/Http/Requests/Domain/WishlistListRequest.php) | **Kiểm tra tham số danh sách yêu thích.** |
| [**ZaloPayCallbackRequest**](../backend/app/Http/Requests/Domain/ZaloPayCallbackRequest.php) | **Kiểm tra dữ liệu ZaloPay gửi về.** |

## Backend: Resource (định dạng dữ liệu trả về)

| Tên | Nghĩa |
| --- | --- |
| [**AddressResource**](../backend/app/Http/Resources/AddressResource.php) | **Dữ liệu địa chỉ trả về API.** |
| [**AdminAuctionResource**](../backend/app/Http/Resources/AdminAuctionResource.php) | **Dữ liệu phiên đấu giá cho quản trị viên.** |
| [**AdminDashboardResource**](../backend/app/Http/Resources/AdminDashboardResource.php) | **Dữ liệu tổng quan cho quản trị viên.** |
| [**AdminOrderResource**](../backend/app/Http/Resources/AdminOrderResource.php) | **Dữ liệu đơn hàng cho quản trị viên.** |
| [**AdminPaymentResource**](../backend/app/Http/Resources/AdminPaymentResource.php) | **Dữ liệu thanh toán cho quản trị viên.** |
| [**AdminReviewResource**](../backend/app/Http/Resources/AdminReviewResource.php) | **Dữ liệu đánh giá cho quản trị viên.** |
| [**AdminUserResource**](../backend/app/Http/Resources/AdminUserResource.php) | **Dữ liệu người dùng cho quản trị viên.** |
| [**AuctionResource**](../backend/app/Http/Resources/AuctionResource.php) | **Dữ liệu phiên đấu giá trả về API.** |
| [**AuthUserResource**](../backend/app/Http/Resources/AuthUserResource.php) | **Dữ liệu người đang đăng nhập.** |
| [**BidResource**](../backend/app/Http/Resources/BidResource.php) | **Dữ liệu lượt trả giá.** |
| [**CartItemResource**](../backend/app/Http/Resources/CartItemResource.php) | **Dữ liệu một món trong giỏ.** |
| [**CartResource**](../backend/app/Http/Resources/CartResource.php) | **Dữ liệu giỏ hàng.** |
| [**CategoryResource**](../backend/app/Http/Resources/CategoryResource.php) | **Dữ liệu danh mục.** |
| [**ConversationResource**](../backend/app/Http/Resources/ConversationResource.php) | **Dữ liệu hội thoại.** |
| [**FeePaymentClaimResource**](../backend/app/Http/Resources/FeePaymentClaimResource.php) | **Dữ liệu báo chuyển khoản phí sàn.** |
| [**LedgerEntryResource**](../backend/app/Http/Resources/LedgerEntryResource.php) | **Dữ liệu một dòng sổ công nợ.** |
| [**ManagedProductResource**](../backend/app/Http/Resources/ManagedProductResource.php) | **Dữ liệu tin đăng cho người bán và quản trị viên (thêm tồn kho, quyền sửa).** |
| [**ManagedShopResource**](../backend/app/Http/Resources/ManagedShopResource.php) | **Dữ liệu gian hàng cho chủ gian hàng và quản trị viên.** |
| [**MessageResource**](../backend/app/Http/Resources/MessageResource.php) | **Dữ liệu tin nhắn.** |
| [**NotificationResource**](../backend/app/Http/Resources/NotificationResource.php) | **Dữ liệu thông báo.** |
| [**OrderItemResource**](../backend/app/Http/Resources/OrderItemResource.php) | **Dữ liệu một món trong đơn.** |
| [**OrderResource**](../backend/app/Http/Resources/OrderResource.php) | **Dữ liệu đơn hàng.** |
| [**PaymentResource**](../backend/app/Http/Resources/PaymentResource.php) | **Dữ liệu lượt thanh toán.** |
| [**PriceOfferResource**](../backend/app/Http/Resources/PriceOfferResource.php) | **Dữ liệu thương lượng giá.** |
| [**ProductImageResource**](../backend/app/Http/Resources/ProductImageResource.php) | **Dữ liệu ảnh sản phẩm.** |
| [**ProductResource**](../backend/app/Http/Resources/ProductResource.php) | **Dữ liệu sản phẩm công khai.** |
| [**ProductVideoResource**](../backend/app/Http/Resources/ProductVideoResource.php) | **Dữ liệu video sản phẩm.** |
| [**ReportResource**](../backend/app/Http/Resources/ReportResource.php) | **Dữ liệu báo cáo vi phạm.** |
| [**ReturnRequestResource**](../backend/app/Http/Resources/ReturnRequestResource.php) | **Dữ liệu yêu cầu trả hàng.** |
| [**ReviewResource**](../backend/app/Http/Resources/ReviewResource.php) | **Dữ liệu đánh giá sản phẩm.** |
| [**SellerDashboardResource**](../backend/app/Http/Resources/SellerDashboardResource.php) | **Dữ liệu thống kê của người bán.** |
| [**SellerRevenueResource**](../backend/app/Http/Resources/SellerRevenueResource.php) | **Dữ liệu doanh thu của người bán.** |
| [**ShopAppealResource**](../backend/app/Http/Resources/ShopAppealResource.php) | **Dữ liệu kháng nghị.** |
| [**ShopOrderResource**](../backend/app/Http/Resources/ShopOrderResource.php) | **Dữ liệu phần đơn theo gian hàng.** |
| [**ShopResource**](../backend/app/Http/Resources/ShopResource.php) | **Dữ liệu gian hàng công khai.** |
| [**ShopReviewResource**](../backend/app/Http/Resources/ShopReviewResource.php) | **Dữ liệu đánh giá gian hàng.** |
| [**VideoCommentResource**](../backend/app/Http/Resources/VideoCommentResource.php) | **Dữ liệu bình luận video.** |
| [**VideoDiscoveryResource**](../backend/app/Http/Resources/VideoDiscoveryResource.php) | **Dữ liệu video khám phá, kèm sản phẩm và phiên đấu giá.** |
| [**VoucherMissionResource**](../backend/app/Http/Resources/VoucherMissionResource.php) | **Dữ liệu nhiệm vụ nhận voucher.** |
| [**VoucherResource**](../backend/app/Http/Resources/VoucherResource.php) | **Dữ liệu voucher.** |
| [**WalletVoucherResource**](../backend/app/Http/Resources/WalletVoucherResource.php) | **Dữ liệu voucher trong kho của người mua.** |

## Backend: thành phần khác

| Tên | Nghĩa |
| --- | --- |
| [**AdvisorUnavailable**](../backend/app/Exceptions/AdvisorUnavailable.php) | **Lỗi: chatbot chưa cấu hình hoặc đang bận.** |
| [**CheckoutPlanChanged**](../backend/app/Exceptions/CheckoutPlanChanged.php) | **Lỗi nội bộ: giỏ hàng thay đổi trong lúc đặt hàng, cần thử lại.** |
| [**TemporaryPasswordNotification**](../backend/app/Notifications/TemporaryPasswordNotification.php) | **Email gửi mật khẩu tạm.** |
| [**VerifyEmailNotification**](../backend/app/Notifications/VerifyEmailNotification.php) | **Email xác minh tài khoản.** |
| [**AppServiceProvider**](../backend/app/Providers/AppServiceProvider.php) | **Cấu hình chung khi ứng dụng khởi động.** |
| `boot()` | Cấu hình đường dẫn đặt lại mật khẩu và giới hạn số lần gọi API. |

## Frontend: View (màn hình)

| Tên | Nghĩa |
| --- | --- |
| [**AccountView.vue**](../frontend/src/views/AccountView.vue) | **Trang tài khoản.** |
| [**AddressesView.vue**](../frontend/src/views/AddressesView.vue) | **Trang sổ địa chỉ.** |
| [**AdminAuctionsView.vue**](../frontend/src/views/AdminAuctionsView.vue) | **Quản trị: phiên đấu giá.** |
| [**AdminCategoriesView.vue**](../frontend/src/views/AdminCategoriesView.vue) | **Quản trị: danh mục.** |
| [**AdminDashboardView.vue**](../frontend/src/views/AdminDashboardView.vue) | **Quản trị: tổng quan.** |
| [**AdminFinanceView.vue**](../frontend/src/views/AdminFinanceView.vue) | **Quản trị: doanh thu sàn và công nợ gian hàng.** |
| [**AdminOrdersView.vue**](../frontend/src/views/AdminOrdersView.vue) | **Quản trị: đơn hàng.** |
| [**AdminPaymentsView.vue**](../frontend/src/views/AdminPaymentsView.vue) | **Quản trị: đối soát thanh toán.** |
| [**AdminProductsView.vue**](../frontend/src/views/AdminProductsView.vue) | **Quản trị: tin đăng.** |
| [**AdminReviewsView.vue**](../frontend/src/views/AdminReviewsView.vue) | **Quản trị: đánh giá sản phẩm.** |
| [**AdminShopAppealsView.vue**](../frontend/src/views/AdminShopAppealsView.vue) | **Quản trị: kháng nghị gian hàng.** |
| [**AdminShopsView.vue**](../frontend/src/views/AdminShopsView.vue) | **Quản trị: gian hàng.** |
| [**AdminUsersView.vue**](../frontend/src/views/AdminUsersView.vue) | **Quản trị: người dùng.** |
| [**AuctionArenaView.vue**](../frontend/src/views/AuctionArenaView.vue) | **Phòng đấu giá (người mua và người bán).** |
| [**AuctionCheckoutView.vue**](../frontend/src/views/AuctionCheckoutView.vue) | **Đặt hàng sau khi thắng đấu giá.** |
| [**AuctionsView.vue**](../frontend/src/views/AuctionsView.vue) | **Danh sách phiên đấu giá.** |
| [**CartView.vue**](../frontend/src/views/CartView.vue) | **Trang giỏ hàng.** |
| [**ChangePasswordView.vue**](../frontend/src/views/ChangePasswordView.vue) | **Trang đổi mật khẩu.** |
| [**CheckoutView.vue**](../frontend/src/views/CheckoutView.vue) | **Trang đặt hàng.** |
| [**ForbiddenView.vue**](../frontend/src/views/ForbiddenView.vue) | **Trang báo không có quyền (403).** |
| [**ForgotPasswordView.vue**](../frontend/src/views/ForgotPasswordView.vue) | **Trang quên mật khẩu.** |
| [**HomeView.vue**](../frontend/src/views/HomeView.vue) | **Trang chủ.** |
| [**LoginView.vue**](../frontend/src/views/LoginView.vue) | **Trang đăng nhập.** |
| [**MyAdsView.vue**](../frontend/src/views/MyAdsView.vue) | **Quản lý tin đăng của người bán.** |
| [**MyVouchersView.vue**](../frontend/src/views/MyVouchersView.vue) | **Kho voucher của người mua.** |
| [**NotFoundView.vue**](../frontend/src/views/NotFoundView.vue) | **Trang không tìm thấy (404).** |
| [**NotificationsView.vue**](../frontend/src/views/NotificationsView.vue) | **Trang thông báo.** |
| [**OffersView.vue**](../frontend/src/views/OffersView.vue) | **Danh sách thương lượng giá.** |
| [**OrdersView.vue**](../frontend/src/views/OrdersView.vue) | **Danh sách đơn hàng (người mua và người bán).** |
| [**OrderView.vue**](../frontend/src/views/OrderView.vue) | **Chi tiết đơn hàng (người mua và người bán).** |
| [**PaymentResultView.vue**](../frontend/src/views/PaymentResultView.vue) | **Trang kết quả thanh toán ZaloPay.** |
| [**ProductsView.vue**](../frontend/src/views/ProductsView.vue) | **Tìm kiếm và lọc sản phẩm.** |
| [**ProductView.vue**](../frontend/src/views/ProductView.vue) | **Chi tiết sản phẩm.** |
| [**ProfileView.vue**](../frontend/src/views/ProfileView.vue) | **Trang hồ sơ cá nhân.** |
| [**RegisterView.vue**](../frontend/src/views/RegisterView.vue) | **Trang đăng ký.** |
| [**ReportsView.vue**](../frontend/src/views/ReportsView.vue) | **Báo cáo vi phạm (người dùng và quản trị).** |
| [**ResetPasswordView.vue**](../frontend/src/views/ResetPasswordView.vue) | **Trang đặt lại mật khẩu.** |
| [**ReturnsView.vue**](../frontend/src/views/ReturnsView.vue) | **Yêu cầu trả hàng (người bán và quản trị).** |
| [**SellerAuctionsView.vue**](../frontend/src/views/SellerAuctionsView.vue) | **Người bán: phiên đấu giá.** |
| [**SellerDashboardView.vue**](../frontend/src/views/SellerDashboardView.vue) | **Người bán: thống kê gian hàng.** |
| [**SellerFinanceView.vue**](../frontend/src/views/SellerFinanceView.vue) | **Người bán: thu nhập và phí sàn.** |
| [**SellerInventoryView.vue**](../frontend/src/views/SellerInventoryView.vue) | **Người bán: tồn kho.** |
| [**SellerProductEditView.vue**](../frontend/src/views/SellerProductEditView.vue) | **Người bán: tạo và sửa tin đăng.** |
| [**SellerShopView.vue**](../frontend/src/views/SellerShopView.vue) | **Người bán: gian hàng của tôi.** |
| [**ShopsView.vue**](../frontend/src/views/ShopsView.vue) | **Danh sách gian hàng.** |
| [**ShopView.vue**](../frontend/src/views/ShopView.vue) | **Trang một gian hàng.** |
| [**StaticPageView.vue**](../frontend/src/views/StaticPageView.vue) | **Các trang thông tin: trợ giúp, an toàn, liên hệ, giới thiệu, điều khoản, bảo mật.** |
| [**VerifyEmailView.vue**](../frontend/src/views/VerifyEmailView.vue) | **Trang xác minh email.** |
| [**VouchersView.vue**](../frontend/src/views/VouchersView.vue) | **Quản lý mã giảm giá (người bán và quản trị).** |
| [**WishlistView.vue**](../frontend/src/views/WishlistView.vue) | **Trang sản phẩm yêu thích.** |

## Frontend: Component (thành phần giao diện)

| Tên | Nghĩa |
| --- | --- |
| [**AccountNav.vue**](../frontend/src/components/account/AccountNav.vue) | **Menu trang tài khoản.** |
| [**AvatarPicker.vue**](../frontend/src/components/account/AvatarPicker.vue) | **Đổi ảnh đại diện.** |
| [**PicturePicker.vue**](../frontend/src/components/account/PicturePicker.vue) | **Nút chọn và lưu ảnh (ảnh đại diện, logo).** |
| [**AddToCart.vue**](../frontend/src/components/AddToCart.vue) | **Nút thêm vào giỏ và mua ngay.** |
| [**AdminRating.vue**](../frontend/src/components/admin/AdminRating.vue) | **Số sao trong trang quản trị.** |
| [**AdminRecordHeader.vue**](../frontend/src/components/admin/AdminRecordHeader.vue) | **Đầu mục chi tiết trong trang quản trị.** |
| [**AdminShell.vue**](../frontend/src/components/admin/AdminShell.vue) | **Khung trang quản trị.** |
| [**AdminModerationPanel.vue**](../frontend/src/components/AdminModerationPanel.vue) | **Bảng quản lý dùng chung cho người dùng và đánh giá.** |
| [**AdvisorChat.vue**](../frontend/src/components/advisor/AdvisorChat.vue) | **Khung chat tư vấn giá với Passi.** |
| [**AdvisorMascot.vue**](../frontend/src/components/advisor/AdvisorMascot.vue) | **Hình robot Passi.** |
| [**AuctionCard.vue**](../frontend/src/components/auction/AuctionCard.vue) | **Thẻ phiên đấu giá.** |
| [**AuctionCountdown.vue**](../frontend/src/components/auction/AuctionCountdown.vue) | **Đồng hồ đếm ngược.** |
| [**AuctionOrderSource.vue**](../frontend/src/components/auction/AuctionOrderSource.vue) | **Ghi chú đơn hàng đến từ đấu giá.** |
| [**AuctionWatchBar.vue**](../frontend/src/components/auction/AuctionWatchBar.vue) | **Nút theo dõi và chia sẻ phiên.** |
| [**OutbidToasts.vue**](../frontend/src/components/auction/OutbidToasts.vue) | **Thông báo nổi khi bị trả giá cao hơn.** |
| [**AuthShell.vue**](../frontend/src/components/auth/AuthShell.vue) | **Khung trang đăng nhập, đăng ký, mật khẩu.** |
| [**GoogleSignInButton.vue**](../frontend/src/components/auth/GoogleSignInButton.vue) | **Nút đăng nhập bằng Google.** |
| [**AuthForm.vue**](../frontend/src/components/AuthForm.vue) | **Biểu mẫu đăng nhập và đăng ký.** |
| [**CartLink.vue**](../frontend/src/components/CartLink.vue) | **Biểu tượng giỏ hàng trên đầu trang.** |
| [**ChatDrawer.vue**](../frontend/src/components/chat/ChatDrawer.vue) | **Khung tin nhắn trượt ra.** |
| [**ChatLauncher.vue**](../frontend/src/components/chat/ChatLauncher.vue) | **Nút mở tin nhắn.** |
| [**ChatSellerButton.vue**](../frontend/src/components/chat/ChatSellerButton.vue) | **Nút nhắn tin cho người bán.** |
| [**CollectionPager.vue**](../frontend/src/components/CollectionPager.vue) | **Nút chuyển trang của danh sách.** |
| [**DomainFeedback.vue**](../frontend/src/components/DomainFeedback.vue) | **Hiển thị đang tải, lỗi hoặc thành công.** |
| [**DomainField.vue**](../frontend/src/components/DomainField.vue) | **Ô nhập liệu kèm nhãn và lỗi.** |
| [**FavoriteButton.vue**](../frontend/src/components/FavoriteButton.vue) | **Nút yêu thích.** |
| [**HomeAuctions.vue**](../frontend/src/components/home/HomeAuctions.vue) | **Đấu giá đang diễn ra trên trang chủ.** |
| [**HomeDiscovery.vue**](../frontend/src/components/home/HomeDiscovery.vue) | **Khu khám phá video và đấu giá.** |
| [**HomeHero.vue**](../frontend/src/components/home/HomeHero.vue) | **Phần đầu trang chủ: giới thiệu, tìm kiếm, danh mục.** |
| [**HomePromoBanner.vue**](../frontend/src/components/home/HomePromoBanner.vue) | **Banner tin nổi bật.** |
| [**HomeTabs.vue**](../frontend/src/components/home/HomeTabs.vue) | **Các tab tin đăng trên trang chủ.** |
| [**VideoComments.vue**](../frontend/src/components/home/VideoComments.vue) | **Bình luận của video.** |
| [**VideoReviewCard.vue**](../frontend/src/components/home/VideoReviewCard.vue) | **Thẻ video đánh giá.** |
| [**VideoTheater.vue**](../frontend/src/components/home/VideoTheater.vue) | **Trình xem video lớn.** |
| [**AreaPickerDialog.vue**](../frontend/src/components/layout/AreaPickerDialog.vue) | **Hộp thoại chọn khu vực.** |
| [**MobileTabBar.vue**](../frontend/src/components/layout/MobileTabBar.vue) | **Thanh điều hướng dưới cùng trên điện thoại.** |
| [**ModeSwitcher.vue**](../frontend/src/components/layout/ModeSwitcher.vue) | **Chuyển chế độ sử dụng (chỉ đổi lối tắt, không đổi quyền).** |
| [**NavDrawer.vue**](../frontend/src/components/layout/NavDrawer.vue) | **Menu trượt: danh mục và trang chính.** |
| [**SiteFooter.vue**](../frontend/src/components/layout/SiteFooter.vue) | **Chân trang.** |
| [**LedgerTable.vue**](../frontend/src/components/LedgerTable.vue) | **Bảng sổ công nợ.** |
| [**LogoutButton.vue**](../frontend/src/components/LogoutButton.vue) | **Nút đăng xuất.** |
| [**NotificationBell.vue**](../frontend/src/components/notifications/NotificationBell.vue) | **Chuông thông báo.** |
| [**NotificationList.vue**](../frontend/src/components/notifications/NotificationList.vue) | **Danh sách thông báo.** |
| [**OfferCard.vue**](../frontend/src/components/offers/OfferCard.vue) | **Thẻ một cuộc thương lượng giá.** |
| [**OfferPanel.vue**](../frontend/src/components/offers/OfferPanel.vue) | **Khung trả giá trên trang sản phẩm.** |
| [**FirstTimeGuide.vue**](../frontend/src/components/onboarding/FirstTimeGuide.vue) | **Hướng dẫn lần đầu sử dụng.** |
| [**OrderItems.vue**](../frontend/src/components/OrderItems.vue) | **Các món trong đơn hàng.** |
| [**OrderShipping.vue**](../frontend/src/components/OrderShipping.vue) | **Địa chỉ giao hàng của đơn.** |
| [**OrderTimeline.vue**](../frontend/src/components/OrderTimeline.vue) | **Tiến trình của đơn hàng.** |
| [**PaymentAttempts.vue**](../frontend/src/components/PaymentAttempts.vue) | **Các lượt thanh toán ZaloPay của đơn.** |
| [**ProductCard.vue**](../frontend/src/components/ProductCard.vue) | **Thẻ sản phẩm trong danh sách.** |
| [**ProductFilters.vue**](../frontend/src/components/ProductFilters.vue) | **Bộ lọc sản phẩm.** |
| [**ProductGallery.vue**](../frontend/src/components/ProductGallery.vue) | **Bộ ảnh trên trang sản phẩm.** |
| [**ProductImagesEditor.vue**](../frontend/src/components/ProductImagesEditor.vue) | **Người bán quản lý ảnh sản phẩm.** |
| [**ProductPhoto.vue**](../frontend/src/components/ProductPhoto.vue) | **Hiển thị một ảnh sản phẩm.** |
| [**ProductReviews.vue**](../frontend/src/components/ProductReviews.vue) | **Đánh giá trên trang sản phẩm.** |
| [**ProductSearch.vue**](../frontend/src/components/ProductSearch.vue) | **Ô tìm kiếm có gợi ý.** |
| [**ProductSuggestions.vue**](../frontend/src/components/ProductSuggestions.vue) | **Sản phẩm gợi ý, tương tự hoặc mới nhất.** |
| [**ProductVideos.vue**](../frontend/src/components/ProductVideos.vue) | **Video trên trang sản phẩm.** |
| [**ProductVideosEditor.vue**](../frontend/src/components/ProductVideosEditor.vue) | **Người bán quản lý video sản phẩm.** |
| [**ReportDialog.vue**](../frontend/src/components/ReportDialog.vue) | **Hộp thoại báo cáo vi phạm.** |
| [**ReturnCard.vue**](../frontend/src/components/returns/ReturnCard.vue) | **Thẻ một yêu cầu trả hàng.** |
| [**ReturnPanel.vue**](../frontend/src/components/returns/ReturnPanel.vue) | **Khung trả hàng trong trang đơn.** |
| [**ReturnRequestForm.vue**](../frontend/src/components/returns/ReturnRequestForm.vue) | **Biểu mẫu yêu cầu trả hàng.** |
| [**RevenueChart.vue**](../frontend/src/components/RevenueChart.vue) | **Biểu đồ doanh thu.** |
| [**ReviewEditor.vue**](../frontend/src/components/ReviewEditor.vue) | **Xem, viết hoặc sửa đánh giá của một món đã mua.** |
| [**ReviewForm.vue**](../frontend/src/components/ReviewForm.vue) | **Biểu mẫu đánh giá sản phẩm.** |
| [**AuctionLockNotice.vue**](../frontend/src/components/seller/AuctionLockNotice.vue) | **Báo sản phẩm đang bị giữ cho đấu giá.** |
| [**InventoryBadge.vue**](../frontend/src/components/seller/InventoryBadge.vue) | **Nhãn tình trạng tồn kho.** |
| [**PriceSuggestion.vue**](../frontend/src/components/seller/PriceSuggestion.vue) | **Gợi ý giá khi đăng tin.** |
| [**QuickListingDialog.vue**](../frontend/src/components/seller/QuickListingDialog.vue) | **Hộp thoại đăng bán nhanh.** |
| [**SellerActionCenter.vue**](../frontend/src/components/seller/SellerActionCenter.vue) | **Việc người bán cần xử lý.** |
| [**SellerProductEditor.vue**](../frontend/src/components/seller/SellerProductEditor.vue) | **Biểu mẫu tạo và sửa tin đăng.** |
| [**SellerShell.vue**](../frontend/src/components/seller/SellerShell.vue) | **Khung trang người bán.** |
| [**ShopAppealPanel.vue**](../frontend/src/components/seller/ShopAppealPanel.vue) | **Khung gửi kháng nghị khi gian hàng bị khóa.** |
| [**useSellerIdentity.js**](../frontend/src/components/seller/useSellerIdentity.js) | **Tên và trạng thái gian hàng trên khung người bán.** |
| `useSellerIdentity()` | Chuyển thông tin gian hàng của trang lên khung người bán. |
| [**ShopProducts.vue**](../frontend/src/components/ShopProducts.vue) | **Sản phẩm của gian hàng.** |
| [**ShopReviews.vue**](../frontend/src/components/ShopReviews.vue) | **Đánh giá của gian hàng.** |
| [**ShopVoucherStrip.vue**](../frontend/src/components/ShopVoucherStrip.vue) | **Dải voucher của gian hàng.** |
| [**AccessibleDialog.vue**](../frontend/src/components/ui/AccessibleDialog.vue) | **Hộp thoại dùng chung.** |
| [**AppIcon.vue**](../frontend/src/components/ui/AppIcon.vue) | **Bộ biểu tượng dùng chung.** |
| [**BrandLogo.vue**](../frontend/src/components/ui/BrandLogo.vue) | **Logo Passdi.** |
| [**ConfirmDelete.vue**](../frontend/src/components/ui/ConfirmDelete.vue) | **Xác nhận trước khi xóa địa chỉ.** |
| [**DetailSheet.vue**](../frontend/src/components/ui/DetailSheet.vue) | **Khung chi tiết trượt ra cạnh danh sách.** |
| [**EmptyState.vue**](../frontend/src/components/ui/EmptyState.vue) | **Thông báo danh sách trống.** |
| [**FilterSheet.vue**](../frontend/src/components/ui/FilterSheet.vue) | **Khung bộ lọc thu gọn.** |
| [**IconButton.vue**](../frontend/src/components/ui/IconButton.vue) | **Nút dạng biểu tượng.** |
| [**LoadingState.vue**](../frontend/src/components/ui/LoadingState.vue) | **Trạng thái đang tải.** |
| [**MoneyInput.vue**](../frontend/src/components/ui/MoneyInput.vue) | **Ô nhập số tiền.** |
| [**PageHeader.vue**](../frontend/src/components/ui/PageHeader.vue) | **Tiêu đề trang.** |
| [**ProductGridSkeleton.vue**](../frontend/src/components/ui/ProductGridSkeleton.vue) | **Khung chờ của lưới sản phẩm.** |
| [**ShopLockedBadge.vue**](../frontend/src/components/ui/ShopLockedBadge.vue) | **Nhãn gian hàng đang bị khóa.** |
| [**SkeletonBlock.vue**](../frontend/src/components/ui/SkeletonBlock.vue) | **Một khối chờ tải.** |
| [**SkeletonState.vue**](../frontend/src/components/ui/SkeletonState.vue) | **Khung chờ tải nội dung.** |
| [**StarPicker.vue**](../frontend/src/components/ui/StarPicker.vue) | **Chọn số sao.** |
| [**StarRating.vue**](../frontend/src/components/ui/StarRating.vue) | **Hiển thị số sao.** |
| [**StatusBadge.vue**](../frontend/src/components/ui/StatusBadge.vue) | **Nhãn trạng thái.** |
| [**ThemeChoices.vue**](../frontend/src/components/ui/ThemeChoices.vue) | **Chọn giao diện: theo máy, sáng, tối.** |
| [**ThemeToggle.vue**](../frontend/src/components/ui/ThemeToggle.vue) | **Nút đổi sáng, tối.** |
| [**UserAvatar.vue**](../frontend/src/components/ui/UserAvatar.vue) | **Ảnh đại diện hoặc chữ cái đầu tên.** |
| [**VoucherMissionsPanel.vue**](../frontend/src/components/VoucherMissionsPanel.vue) | **Quản lý nhiệm vụ nhận voucher.** |
| [**VoucherPicker.vue**](../frontend/src/components/VoucherPicker.vue) | **Chọn voucher khi đặt hàng.** |

## Frontend: API (gọi backend)

| Tên | Nghĩa |
| --- | --- |
| [**address.api.js**](../frontend/src/api/address.api.js) | **Gọi API sổ địa chỉ.** |
| [**admin.api.js**](../frontend/src/api/admin.api.js) | **Gọi API quản trị: tổng quan, người dùng, đánh giá, đơn hàng, đối soát, đấu giá.** |
| [**advisor.api.js**](../frontend/src/api/advisor.api.js) | **Gọi API chatbot tư vấn giá.** |
| `askAdvisor()` | Gửi câu hỏi (có thể kèm ảnh) cho chatbot. |
| [**auction.api.js**](../frontend/src/api/auction.api.js) | **Gọi API đấu giá.** |
| `checkoutAuction()` | Đặt hàng cho phiên đã thắng. |
| [**auth.api.js**](../frontend/src/api/auth.api.js) | **Gọi API đăng ký, đăng nhập, xác minh email, mật khẩu.** |
| `getCsrfCookie()` | Lấy cookie CSRF trước khi ghi dữ liệu. |
| `login()` | Đăng nhập. |
| `googleLogin()` | Đăng nhập bằng Google. |
| `register()` | Đăng ký. |
| `verifyEmail()` | Xác minh email bằng đường dẫn. |
| `verifyEmailCode()` | Xác minh email bằng mã 6 số. |
| `resendVerification()` | Gửi lại email xác minh. |
| `logout()` | Đăng xuất. |
| `me()` | Lấy thông tin người đang đăng nhập. |
| `googleAuthError()` | Câu báo lỗi khi đăng nhập Google. |
| `authError()` | Câu báo lỗi khi đăng nhập. |
| `forgotPassword()` | Xin mật khẩu tạm. |
| `changePassword()` | Đổi mật khẩu. |
| `resetPassword()` | Đặt lại mật khẩu bằng đường dẫn. |
| [**axios.js**](../frontend/src/api/axios.js) | **Cấu hình axios dùng chung để gọi backend.** |
| [**cart.api.js**](../frontend/src/api/cart.api.js) | **Gọi API giỏ hàng.** |
| [**catalogOptions.js**](../frontend/src/api/catalogOptions.js) | **Danh sách lựa chọn danh mục và gian hàng cho bộ lọc.** |
| `pages()` | Tải lần lượt mọi trang của một danh sách. |
| `categoryOptions()` | Lựa chọn danh mục, thụt đầu dòng theo cấp. |
| `shopOptions()` | Lựa chọn gian hàng. |
| [**category.api.js**](../frontend/src/api/category.api.js) | **Gọi API danh mục.** |
| [**domain.api.js**](../frontend/src/api/domain.api.js) | **Các hàm gọi API dùng chung.** |
| `read()` | Gọi GET. |
| `mutate()` | Gọi POST, PATCH, DELETE (lấy CSRF trước). |
| `domainError()` | Đổi lỗi từ API sang câu tiếng Việt. |
| [**finance.api.js**](../frontend/src/api/finance.api.js) | **Gọi API hoa hồng, phí sàn và công nợ.** |
| [**inventory.api.js**](../frontend/src/api/inventory.api.js) | **Gọi API tồn kho của người bán.** |
| [**messaging.api.js**](../frontend/src/api/messaging.api.js) | **Gọi API tin nhắn.** |
| `sendMessage()` | Gửi tin nhắn chữ hoặc kèm tệp. |
| [**notification.api.js**](../frontend/src/api/notification.api.js) | **Gọi API thông báo.** |
| [**offer.api.js**](../frontend/src/api/offer.api.js) | **Gọi API thương lượng giá.** |
| [**order.api.js**](../frontend/src/api/order.api.js) | **Gọi API đặt hàng và đơn hàng.** |
| `checkout()` | Đặt hàng từ giỏ. |
| [**payment.api.js**](../frontend/src/api/payment.api.js) | **Gọi API thanh toán ZaloPay.** |
| `queryPayment()` | Hỏi lại trạng thái thanh toán. |
| `retryPayment()` | Thanh toán lại. |
| `gatewayUrl()` | Chỉ chấp nhận đường dẫn thuộc zalopay.vn. |
| `redirectToGateway()` | Mở trang thanh toán ZaloPay. |
| `paymentResultPath()` | Đường dẫn trang kết quả thanh toán. |
| [**priceSuggestion.api.js**](../frontend/src/api/priceSuggestion.api.js) | **Gọi API gợi ý giá.** |
| [**product.api.js**](../frontend/src/api/product.api.js) | **Gọi API sản phẩm: công khai, người bán, quản trị.** |
| `uploadProductImages()` | Tải ảnh sản phẩm lên. |
| [**productVideo.api.js**](../frontend/src/api/productVideo.api.js) | **Gọi API video sản phẩm.** |
| `uploadVideo()` | Tải video lên và báo tiến độ. |
| [**profile.api.js**](../frontend/src/api/profile.api.js) | **Gọi API hồ sơ cá nhân.** |
| `uploadAvatar()` | Đổi ảnh đại diện. |
| `shrinkPicture()` | Cắt vuông và thu nhỏ ảnh trước khi gửi. |
| [**recommendation.api.js**](../frontend/src/api/recommendation.api.js) | **Gọi API gợi ý sản phẩm.** |
| [**report.api.js**](../frontend/src/api/report.api.js) | **Gọi API báo cáo vi phạm.** |
| [**return.api.js**](../frontend/src/api/return.api.js) | **Gọi API trả hàng.** |
| [**review.api.js**](../frontend/src/api/review.api.js) | **Gọi API đánh giá sản phẩm.** |
| `uploadReviewVideo()` | Gắn video vào đánh giá. |
| [**sellerDashboard.api.js**](../frontend/src/api/sellerDashboard.api.js) | **Gọi API thống kê của người bán.** |
| [**shop.api.js**](../frontend/src/api/shop.api.js) | **Gọi API gian hàng và đánh giá gian hàng.** |
| `uploadShopLogo()` | Đổi logo gian hàng. |
| [**shopAppeal.api.js**](../frontend/src/api/shopAppeal.api.js) | **Gọi API kháng nghị gian hàng.** |
| [**videoComment.api.js**](../frontend/src/api/videoComment.api.js) | **Gọi API bình luận video.** |
| [**voucher.api.js**](../frontend/src/api/voucher.api.js) | **Gọi API voucher, kho voucher và nhiệm vụ.** |
| [**wishlist.api.js**](../frontend/src/api/wishlist.api.js) | **Gọi API sản phẩm yêu thích.** |

## Frontend: Composable (logic dùng chung)

| Tên | Nghĩa |
| --- | --- |
| [**auctionEcho.js**](../frontend/src/composables/auctionEcho.js) | **Kết nối realtime (Reverb) dùng chung.** |
| `ensureEcho()` | Tạo kết nối khi cần lần đầu. |
| `subscribeRealtime()` | Đăng ký nghe một kênh; trả về hàm hủy đăng ký. |
| `reconnectRealtime()` | Kết nối lại. |
| `disconnectRealtime()` | Ngắt kết nối và dọn dẹp. |
| [**auctionPresentation.js**](../frontend/src/composables/auctionPresentation.js) | **Các hàm hiển thị cho đấu giá.** |
| `amountCents()` | Đổi số tiền sang số nguyên để tính chính xác. |
| `centsAmount()` | Đổi ngược số nguyên về chuỗi số tiền. |
| `parseBidInput()` | Đọc số tiền người dùng gõ. |
| `quickBid()` | Tính mức trả giá nhanh. |
| `bidIdentity()` | Tên hiển thị của người trả giá. |
| `bidTime()` | Thời điểm trả giá. |
| `checkoutDeadlineLabel()` | Hạn thanh toán của người thắng. |
| [**auctionTimeSync.js**](../frontend/src/composables/auctionTimeSync.js) | **Đồng hồ khớp giờ máy chủ.** |
| `createAuctionClock()` | Tạo đồng hồ đếm giờ theo giờ máy chủ. |
| [**dashboardPresentation.js**](../frontend/src/composables/dashboardPresentation.js) | **Khoảng ngày dùng cho thống kê.** |
| `reportPreset()` | Tính khoảng 7 ngày, 30 ngày hoặc tháng này. |
| [**orderPresentation.js**](../frontend/src/composables/orderPresentation.js) | **Nhãn và bước tiếp theo của đơn hàng.** |
| [**productPresentation.js**](../frontend/src/composables/productPresentation.js) | **Các hàm hiển thị cho sản phẩm.** |
| `conditionLabel()` | Tên tiếng Việt của tình trạng món đồ. |
| `formatPrice()` | Định dạng giá tiền. |
| `formatSignedPrice()` | Định dạng số tiền có dấu cộng, trừ. |
| `subtractPrice()` | Trừ hai số tiền mà không sai số thập phân. |
| `auctionLockRoute()` | Đường dẫn đến phiên đang giữ sản phẩm. |
| `sellerActions()` | Các thao tác người bán làm được với tin. |
| `timeAgo()` | "3 giờ trước". |
| `compactMoney()` | Số tiền rút gọn: 50K, 1,5tr. |
| `timeUntil()` | Thời gian còn lại. |
| `auctionNote()` | Dòng ghi chú đấu giá trên thẻ sản phẩm. |
| `voucherNote()` | Dòng ghi chú voucher trên thẻ sản phẩm. |
| `voucherSummary()` | Mô tả ngắn voucher giảm bao nhiêu. |
| [**useArea.js**](../frontend/src/composables/useArea.js) | **Khu vực (tỉnh, thành phố) người dùng chọn.** |
| `loadProvinces()` | Tải danh sách tỉnh, thành phố. |
| `useArea()` | Đọc và đổi khu vực đang chọn. |
| `setArea()` | Đổi khu vực và nhớ lại cho lần sau. |
| [**useAuctionCardLive.js**](../frontend/src/composables/useAuctionCardLive.js) | **Cập nhật thẻ đấu giá theo thời gian thực.** |
| `useAuctionCardLive()` | Giữ giá, số lượt và trạng thái trên thẻ luôn mới. |
| `bump()` | Tạo hiệu ứng khi giá vừa đổi. |
| `apply()` | Áp dụng dữ liệu mới, bỏ qua dữ liệu cũ hơn. |
| [**useAuctionCountdown.js**](../frontend/src/composables/useAuctionCountdown.js) | **Đếm ngược phiên đấu giá.** |
| `useAuctionCountdown()` | Trả về thời gian còn lại dạng chữ và cờ báo sắp hết giờ. |
| `tick()` | Tính lại thời gian còn lại mỗi giây. |
| [**useAuctionRealtime.js**](../frontend/src/composables/useAuctionRealtime.js) | **Dữ liệu trực tiếp của phòng đấu giá.** |
| `useAuctionRealtime()` | Tải phiên và nghe lượt trả giá mới. |
| `apply()` | Áp dụng dữ liệu mới, bỏ qua dữ liệu cũ hơn. |
| `refresh()` | Tải lại phiên từ máy chủ. |
| [**useFeedback.js**](../frontend/src/composables/useFeedback.js) | **Trạng thái đang xử lý, lỗi, thành công của biểu mẫu.** |
| `useFeedback()` | Tạo bộ trạng thái phản hồi cho một màn hình. |
| `clear()` | Xóa thông báo cũ. |
| `run()` | Chạy một thao tác và tự ghi nhận kết quả. |
| [**useFirstTime.js**](../frontend/src/composables/useFirstTime.js) | **Hướng dẫn chỉ hiện lần đầu.** |
| `hasSeen()` | Người dùng đã xem hướng dẫn này chưa. |
| `remember()` | Ghi nhớ đã xem. |
| `resetFirstTime()` | Cho xem lại mọi hướng dẫn. |
| `useFirstTime()` | Trạng thái của một hướng dẫn. |
| `markSeen()` | Đánh dấu đã xem. |
| [**useMessaging.js**](../frontend/src/composables/useMessaging.js) | **Toàn bộ trạng thái khung tin nhắn.** |
| `useMessaging()` | Lấy trạng thái tin nhắn dùng chung. |
| `provideMessaging()` | Tạo và chia sẻ trạng thái tin nhắn cho cả trang. |
| `refreshList()` | Tải danh sách hội thoại. |
| `markVisible()` | Đánh dấu đã đọc các tin đang hiện. |
| `refreshMessages()` | Tải tin nhắn mới hoặc cũ hơn. |
| `selectConversation()` | Mở một hội thoại. |
| `send()` | Gửi tin nhắn. |
| `start()` | Bắt đầu nhắn với người bán về một sản phẩm. |
| `stop()` | Dừng hẹn giờ tải lại. |
| `schedule()` | Hẹn giờ tải lại khi không có realtime. |
| `tick()` | Một lượt tải lại định kỳ. |
| `visibility()` | Tạm dừng khi tab bị ẩn, tải lại khi quay về. |
| `back()` | Quay về danh sách hội thoại. |
| `close()` | Đóng khung tin nhắn. |
| `received()` | Xử lý tin nhắn mới nhận qua realtime. |
| `subscribe()` | Nghe kênh riêng của người dùng. |
| `open()` | Mở khung tin nhắn. |
| [**useNotifications.js**](../frontend/src/composables/useNotifications.js) | **Toàn bộ trạng thái thông báo.** |
| `useNotifications()` | Lấy trạng thái thông báo dùng chung. |
| `safeNotificationTarget()` | Chỉ cho mở các trang hợp lệ trong ứng dụng. |
| `provideNotifications()` | Tạo và chia sẻ trạng thái thông báo cho cả trang. |
| `load()` | Tải danh sách thông báo. |
| `receive()` | Nhận thông báo mới qua realtime. |
| `read()` | Đánh dấu một thông báo đã đọc. |
| `readAll()` | Đánh dấu tất cả đã đọc. |
| [**useTheme.js**](../frontend/src/composables/useTheme.js) | **Giao diện sáng và tối.** |
| `resolveTheme()` | Xác định giao diện cần dùng từ lựa chọn và cài đặt máy. |
| `readPreference()` | Đọc lựa chọn đã lưu. |
| `applyTheme()` | Gắn giao diện vào trang. |
| `setThemePreference()` | Lưu lựa chọn mới. |
| `useTheme()` | Đọc và đổi giao diện. |
| `cssVar()` | Đọc giá trị một biến CSS. |
| [**useUserRealtime.js**](../frontend/src/composables/useUserRealtime.js) | **Nghe sự kiện riêng của người dùng.** |
| `useUserRealtime()` | Nhận tin bị trả giá cao hơn. |
| [**useVideoComments.js**](../frontend/src/composables/useVideoComments.js) | **Bình luận của một video.** |
| `useVideoComments()` | Tải, nghe, gửi và ẩn bình luận. |
| `merge()` | Gộp bình luận, bỏ trùng và bỏ bình luận đã ẩn. |
| `insert()` | Thêm bình luận mới. |
| `remove()` | Bỏ bình luận vừa bị ẩn. |
| `refresh()` | Tải lại bình luận. |
| `older()` | Tải bình luận cũ hơn. |
| `send()` | Gửi bình luận. |
| `hide()` | Ẩn bình luận. |

## Frontend: Store (trạng thái dùng chung)

| Tên | Nghĩa |
| --- | --- |
| [**auth.js**](../frontend/src/stores/auth.js) | **Lưu người đang đăng nhập.** |
| `useAuthStore()` | Kho trạng thái đăng nhập dùng chung. |
| `fetchUser()` | Tải thông tin người dùng từ máy chủ. |
| `initialize()` | Kiểm tra phiên đăng nhập một lần khi mở trang. |
| `authenticate()` | Phần chung của đăng nhập thường và Google. |
| `register()` | Đăng ký tài khoản. |
| `logout()` | Đăng xuất. |
| [**cart.js**](../frontend/src/stores/cart.js) | **Lưu giỏ hàng của người dùng.** |
| `useCartStore()` | Kho trạng thái giỏ hàng dùng chung. |
| `reset()` | Xóa dữ liệu giỏ khi đổi tài khoản. |
| `load()` | Tải giỏ hàng. |
| `refreshAfterWrite()` | Tải lại giỏ sau khi thay đổi. |
| `change()` | Phần chung của thêm, sửa, xóa món. |
| [**wishlist.js**](../frontend/src/stores/wishlist.js) | **Lưu trạng thái yêu thích của sản phẩm.** |
| `useWishlistStore()` | Kho trạng thái yêu thích dùng chung. |
| `hydrate()` | Lấy trạng thái ban đầu từ dữ liệu sản phẩm. |
| `toggle()` | Thêm hoặc bỏ yêu thích. |

## Frontend: tiện ích

| Tên | Nghĩa |
| --- | --- |
| [**discoveryQuery.js**](../frontend/src/utils/discoveryQuery.js) | **Làm sạch bộ lọc trên đường dẫn trang sản phẩm.** |
| `normalizeDiscoveryQuery()` | Bỏ tham số không hợp lệ. |
| [**googleIdentity.js**](../frontend/src/utils/googleIdentity.js) | **Tải thư viện đăng nhập của Google.** |
| `googleClientId()` | Mã client id của Google. |
| `loadGoogleIdentity()` | Tải script của Google một lần. |
| [**labels.js**](../frontend/src/utils/labels.js) | **Nhãn tiếng Việt của các trạng thái.** |
| `getStatusLabel()` | Nhãn của một trạng thái theo từng nhóm. |
| `getRoleLabel()` | Nhãn của vai trò. |
| `getSettlementLabel()` | Nhãn tình trạng chốt phiên đấu giá. |
| `getPaymentMethodLabel()` | Nhãn của phương thức thanh toán. |
| `getReconciliationOutcomeLabel()` | Nhãn kết quả đối soát. |
| `formatCancellationReason()` | Câu lý do hủy đơn dễ đọc. |
| [**moneyInput.js**](../frontend/src/utils/moneyInput.js) | **Nhập số tiền kiểu Việt Nam.** |
| `formatMoneyInput()` | Đổi số từ API thành chữ trong ô nhập. |
| `parseMoneyInput()` | Đổi chữ đã gõ thành số gửi API. |
| [**reportPresentation.js**](../frontend/src/utils/reportPresentation.js) | **Nhãn và định dạng ngày cho báo cáo vi phạm.** |
| `reportDate()` | Định dạng ngày giờ của báo cáo. |
| [**validationLabels.js**](../frontend/src/utils/validationLabels.js) | **Đổi lỗi kiểm tra dữ liệu sang tiếng Việt.** |
| `localizeValidationMessage()` | Đổi một câu lỗi. |
| `localizeValidationErrors()` | Đổi toàn bộ lỗi của biểu mẫu. |

## Frontend: khung ứng dụng

| Tên | Nghĩa |
| --- | --- |
| [**App.vue**](../frontend/src/App.vue) | **Thành phần gốc của trang web.** |
| [**brand.js**](../frontend/src/config/brand.js) | **Tên thương hiệu và tiêu đề trang.** |
| `pageTitle()` | Tiêu đề hiển thị trên tab trình duyệt. |
| [**DefaultLayout.vue**](../frontend/src/layouts/DefaultLayout.vue) | **Khung chung của trang: đầu trang, menu, chân trang, tin nhắn, thông báo.** |
| [**main.js**](../frontend/src/main.js) | **Điểm khởi động của ứng dụng Vue.** |
| [**authGuard.js**](../frontend/src/router/authGuard.js) | **Kiểm tra đăng nhập và quyền trước khi vào trang.** |
| `createAuthGuard()` | Tạo hàm chặn: chưa đăng nhập, không phải quản trị viên, hoặc phải đổi mật khẩu. |
| [**index.js**](../frontend/src/router/index.js) | **Khai báo đường dẫn và màn hình tương ứng.** |

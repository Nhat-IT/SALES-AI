<?php
require_once __DIR__.'/includes/permissions.php';
require_login();
$role=sales_role();
if (!in_array($role,['store_admin','manager','employee'],true)) { http_response_code(403); require __DIR__.'/403.php'; exit; }
$pdo=sales_db();$q=$pdo->prepare('SELECT business_type,store_name FROM stores WHERE store_id=? LIMIT 1');$q->execute([sales_store_id()]);$store=$q->fetch()?:[];
$business=(string)($store['business_type']??'other');
$businessNames=['coffee'=>'Quán cà phê / trà','restaurant'=>'Nhà hàng','eatery'=>'Quán ăn','grocery'=>'Tạp hóa','materials'=>'Vật liệu xây dựng','other'=>'Lĩnh vực khác'];
$businessName=$businessNames[$business]??$businessNames['other'];
$steps=[];
if($role==='store_admin'){
 $steps=[
  ['Quản lý nhà cung cấp','Tạo và cập nhật thông tin đơn vị cung ứng trước khi nhập hàng.','suppliers.php','Nhà cung cấp cần có tên; kiểm tra số điện thoại/email để tránh tạo trùng.','Danh sách nhà cung cấp sẵn sàng phục vụ phiếu nhập.'],
  ['Tạo danh mục sản phẩm','Tổ chức sản phẩm theo nhóm phù hợp với loại hình kinh doanh.','categories.php','Thiết lập danh mục trước khi tạo sản phẩm; có thể bổ sung danh mục riêng.','Danh mục giúp tìm kiếm và thống kê sản phẩm.'],
  ['Thêm thông tin sản phẩm','Khai báo tên, danh mục, giá nhập, giá bán, mã vạch và mức tồn tối thiểu.','products.php','Chọn đúng danh mục; kiểm tra đơn vị tính, giá và mã vạch nếu có.','Sản phẩm được đưa vào danh sách bán hàng.'],
  ['Tạo phiếu nhập hàng','Lập phiếu nhập, chọn nhà cung cấp, sản phẩm và số lượng nhận.','purchases.php','Ở phiên bản mã nguồn này, phiếu nhập đang là dữ liệu/bố cục mô phỏng; chưa dùng để cập nhật tồn kho MySQL thực tế.','Phiếu nhập được ghi nhận theo trạng thái xử lý.'],
  ['Xác nhận nhập và kiểm tra kho','Hoàn tất phiếu nhập theo nghiệp vụ và đối chiếu tồn kho sau nhập.','inventory.php','Chỉ xác nhận khi hàng thực tế đã nhận; đối chiếu lịch sử biến động kho.','Đối chiếu giao diện hiện có; chưa thể xem đây là số tồn thực tế được cập nhật từ phiếu nhập.'],
  ['Quản lý khách hàng','Lưu thông tin khách thường xuyên để tra cứu lịch sử và hỗ trợ gợi ý.','customers.php','Số điện thoại nên được kiểm tra để hạn chế trùng khách hàng.','Hồ sơ khách hàng được lưu trong phạm vi cửa hàng.'],
  ['Thực hiện bán hàng','Chọn sản phẩm, kiểm tra tồn, nhập số lượng và chọn khách vãng lai hoặc khách thường xuyên.','sales.php','Có thể thêm nhanh khách thường xuyên ngay tại màn hình bán hàng; khách vãng lai không bắt buộc gắn hồ sơ.','Giỏ hàng được lập và sẵn sàng thanh toán.'],
  ['Thanh toán và xuất hóa đơn','Chọn tiền mặt hoặc chuyển khoản, kiểm tra số tiền và xác nhận giao dịch.','sales.php','Với chuyển khoản, chỉ xác nhận sau khi đối chiếu tiền thực nhận; không chỉ dựa vào ảnh QR.','Đơn hàng và hóa đơn được lưu; tồn kho giảm theo giao dịch bán thành công.'],
  ['Theo dõi hoạt động kinh doanh','Xem doanh thu, đơn hàng, sản phẩm bán chạy và tình hình tồn kho.','reports.php','Chọn đúng khoảng thời gian; đối chiếu báo cáo với lịch sử hóa đơn.','Có số liệu để đánh giá hoạt động cửa hàng.'],
  ['Dự báo AI và quyết định nhập hàng','Chạy dự báo từ lịch sử bán, xem sai số/cảnh báo và tham khảo đề xuất nhập.','forecasts.php','Kết quả phụ thuộc dữ liệu lịch sử; xem xét tồn kho hiện tại trước khi quyết định nhập.','Có thêm cơ sở lập kế hoạch nhập hàng, không thay thế quyết định của người quản lý.'],
 ];
} elseif($role==='manager') {
 $steps=[
  ['Kiểm tra tình hình cửa hàng','Xem tổng quan doanh thu, đơn hàng, sản phẩm và tồn kho.','dashboard.php','Kiểm tra ngày thống kê và các cảnh báo cần xử lý.','Nắm tình hình hoạt động đầu ca hoặc cuối ngày.'],
  ['Rà soát nhà cung cấp','Kiểm tra thông tin và tình trạng nhà cung cấp đang sử dụng.','suppliers.php','Chỉ cập nhật dữ liệu cần thiết; kiểm tra nhà cung cấp trước khi tạo phiếu nhập.','Thông tin nguồn cung được duy trì chính xác.'],
  ['Kiểm tra danh mục và sản phẩm','Rà soát danh mục, giá bán, mã vạch và mức tồn tối thiểu.','products.php','Không tự ý thay đổi giá hoặc dữ liệu nếu chưa được chủ cửa hàng phân quyền/quy trình nội bộ cho phép.','Danh mục hàng hóa phù hợp hoạt động bán.'],
  ['Theo dõi nhập hàng','Kiểm tra phiếu nhập, nhà cung cấp và trạng thái hoàn tất.','purchases.php','Màn hình nhập hàng hiện là bản mẫu, chưa đồng bộ giao dịch nhập với kho MySQL; không xác nhận đây là nghiệp vụ nhập kho thực tế.','Có thể xem bố cục phiếu nhập mẫu; dữ liệu chưa phải lịch sử nhập kho thực tế.'],
  ['Kiểm soát tồn kho','Theo dõi tồn, hàng dưới ngưỡng và lịch sử nhập–xuất.','inventory.php','Trang kho hiện là bản mẫu; không dùng số liệu hiển thị để xác nhận tồn kho thực tế.','Tham khảo bố cục cảnh báo; cần hoàn thiện kết nối dữ liệu kho trước khi sử dụng cho quyết định nhập hàng.'],
  ['Quản lý khách hàng','Tra cứu và cập nhật hồ sơ khách hàng, xem lịch sử mua.','customers.php','Kiểm tra trùng số điện thoại và chọn đúng hồ sơ khách.','Dữ liệu khách hàng phục vụ chăm sóc và gợi ý sản phẩm.'],
  ['Giám sát đơn hàng','Theo dõi hóa đơn, trạng thái thanh toán và lịch sử bán.','sales_history.php','Đối chiếu đơn bất thường trước khi xử lý nghiệp vụ tiếp theo.','Nắm được giao dịch bán hàng.'],
  ['Theo dõi báo cáo','Phân tích doanh thu theo thời gian và theo nhân viên nếu báo cáo hỗ trợ.','reports.php','So sánh cùng kỳ và chú ý đơn đã thanh toán/hoàn tất.','Có căn cứ đánh giá hiệu quả kinh doanh.'],
  ['Xem dự báo nhu cầu AI','Chọn sản phẩm/kỳ dự báo, xem kết quả và chỉ số đánh giá.','forecasts.php','Không xem dự báo là số liệu chắc chắn; kiểm tra độ đầy đủ của lịch sử bán.','Có dự báo tham khảo cho kế hoạch hàng hóa.'],
  ['Đề xuất kế hoạch nhập','Đối chiếu lượng đề xuất với tồn kho và nhu cầu thực tế.','inventory.php','Cân nhắc thời gian giao hàng, tồn an toàn và sức chứa kho.','Đưa ra đề xuất nhập hàng phù hợp để trình chủ cửa hàng hoặc thực hiện theo quyền.'],
 ];
} else {
 $steps=[
  ['Mở màn hình bán hàng','Vào chức năng bán hàng được cấp quyền.','sales.php','Nếu không truy cập được, báo quản lý kiểm tra quyền tài khoản.','Màn hình bán hàng sẵn sàng thao tác.'],
  ['Tìm sản phẩm','Tìm theo tên sản phẩm trong danh sách hàng hóa.','sales.php','Kiểm tra đúng mặt hàng và đơn vị tính trước khi thêm.','Chọn đúng sản phẩm cần bán.'],
  ['Kiểm tra giá và tồn kho','Đối chiếu giá bán và số lượng còn khả dụng.','sales.php','Không tự ý thay đổi giá hoặc số tồn; báo quản lý khi có sai lệch.','Tránh bán nhầm giá hoặc vượt tồn kho.'],
  ['Thêm sản phẩm vào giỏ','Chọn sản phẩm và điều chỉnh số lượng cần bán.','sales.php','Hệ thống kiểm tra tồn kho khi xác nhận giao dịch.','Giỏ hàng hiển thị các mặt hàng và tổng tiền.'],
  ['Chọn loại khách hàng','Chọn khách vãng lai hoặc tìm khách thường xuyên theo tên/số điện thoại.','sales.php','Khách vãng lai không cần tạo hồ sơ; khách thường xuyên nên chọn đúng hồ sơ.','Đơn hàng được gắn khách phù hợp.'],
  ['Thêm nhanh khách thường xuyên','Nếu chưa có hồ sơ, dùng nút “Thêm nhanh khách hàng” ngay trên màn hình bán.','sales.php','Tên là bắt buộc; số điện thoại, email và địa chỉ có thể bổ sung. Nếu số điện thoại đã tồn tại, chọn hồ sơ cũ.','Khách mới được lưu vào cửa hàng và tự chọn cho đơn hiện tại; giỏ hàng không bị xóa.'],
  ['Kiểm tra giỏ hàng','Rà soát mặt hàng, số lượng, giảm giá và tổng thanh toán.','sales.php','Nếu khách đổi ý, cập nhật giỏ trước khi thanh toán.','Thông tin đơn hàng chính xác trước khi thu tiền.'],
  ['Nhận thanh toán','Chọn tiền mặt hoặc chuyển khoản và nhập/đối chiếu số tiền.','sales.php','Chuyển khoản phải được xác minh tiền đã vào tài khoản theo quy trình cửa hàng.','Thanh toán được xác nhận đúng phương thức.'],
  ['Hoàn tất và in hóa đơn','Xác nhận giao dịch, mở hóa đơn và in/gửi theo hướng dẫn cửa hàng.','sales.php','Không bấm thanh toán lặp lại; nếu màn hình báo lỗi hãy kiểm tra lịch sử hóa đơn trước.','Hóa đơn được lưu nếu giao dịch thành công.'],
  ['Tra cứu hóa đơn đã bán','Mở lịch sử để tìm và in lại hóa đơn khi được phân quyền.','sales_history.php','Chỉ tra cứu và xử lý theo quyền tài khoản được cấp.','Có thể đối chiếu giao dịch đã thực hiện.'],
 ];
}
$roleFaq=[
 'store_admin'=>[
  ['Ai được phân quyền và quản lý tài khoản nhân viên?','Chủ cửa hàng có quyền quản lý tài khoản và phân vai trò. Quản lý có thể được cấp quyền quản lý người dùng theo hệ thống, nhưng quyền gán vai trò và xóa tài khoản chỉ dành cho Chủ cửa hàng.'],
  ['Có thể đổi loại hình kinh doanh của cửa hàng ở đâu?','Loại hình kinh doanh được Quản trị gốc xác định khi tạo cửa hàng và không thay đổi tại trang cài đặt cửa hàng. Chủ cửa hàng có thể tự quản lý các danh mục chi tiết phù hợp.'],
  ['Có nên dùng dự báo AI để tự động đặt hàng không?','Không nên tự động quyết định chỉ dựa trên dự báo. Hãy đối chiếu nhu cầu dự báo, tồn kho, thời gian cung ứng và sai số trước khi phê duyệt kế hoạch nhập.'],
 ],
 'manager'=>[
  ['Vì sao tôi không thể tự gán vai trò hoặc xóa tài khoản?','Quản lý có thể thao tác quản lý người dùng trong phạm vi quyền được cấp, nhưng gán vai trò và xóa tài khoản là quyền dành cho Chủ cửa hàng.'],
  ['Tôi cần làm gì khi tồn kho thực tế khác số liệu hệ thống?','Ghi nhận sản phẩm và chênh lệch, kiểm tra lịch sử giao dịch; báo Chủ cửa hàng. Lưu ý màn hình Nhập hàng/Kho trong bản mã nguồn hiện tại còn là bản mẫu, chưa đồng bộ hoàn toàn với MySQL.'],
  ['Kết quả dự báo AI có phải lệnh nhập hàng không?','Không. Đây là thông tin hỗ trợ ra quyết định. Quản lý cần kiểm tra dữ liệu lịch sử, tồn kho và tình hình thực tế trước khi đề xuất.'],
 ],
 'employee'=>[
  ['Tôi có thể thêm khách hàng ngay khi bán hàng không?','Có. Chọn nút “Thêm nhanh khách hàng”, nhập tên và thông tin liên hệ nếu có. Khách mới được lưu cho cửa hàng hiện tại và tự chọn vào đơn; giỏ hàng vẫn được giữ.'],
  ['Tại sao tôi không thấy báo cáo, dự báo AI hoặc quản lý kho?','Các chức năng này không nằm trong phạm vi menu nhân viên của cấu hình hiện tại. Liên hệ Chủ cửa hàng hoặc Quản lý nếu cần được cấp quyền phù hợp.'],
  ['Nếu khách chỉ mua một lần, có cần tạo hồ sơ không?','Không. Chọn “Khách vãng lai”. Chỉ tạo hồ sơ khi khách muốn lưu thông tin hoặc cửa hàng cần theo dõi lịch sử mua hàng.'],
 ],
];
$faqs=[
 ['Tại sao không đăng nhập được?','Kiểm tra tên đăng nhập, mật khẩu, trạng thái tài khoản và kết nối mạng. Nếu hệ thống yêu cầu đổi mật khẩu hoặc thiết lập mã PIN, hoàn tất bước đó trước khi sử dụng.'],
 ['Vì sao không thấy một chức năng trên menu?','Menu được lọc theo vai trò. Nếu nghiệp vụ cần thiết nhưng không hiển thị, liên hệ Chủ cửa hàng để kiểm tra quyền; không truy cập bằng cách đoán URL.'],
 ['Khách vãng lai có bắt buộc nhập thông tin không?','Không. Chọn “Khách vãng lai” để tạo đơn không gắn customer_id. Chỉ tạo hồ sơ khi khách muốn lưu thông tin hoặc là khách thường xuyên.'],
 ['Thêm nhanh khách hàng có làm mất giỏ hàng không?','Không. Khi lưu thành công, hồ sơ mới được chọn cho đơn hiện tại và giỏ hàng vẫn được giữ. Nếu số điện thoại đã tồn tại trong cửa hàng, hệ thống đề nghị dùng hồ sơ đó để tránh trùng.'],
 ['Khi nào tồn kho được cập nhật?','Trong mã nguồn hiện tại, luồng bán hàng đã trừ tồn kho và ghi lịch sử xuất kho khi thanh toán thành công. Màn hình nhập hàng/kho vẫn là bản mẫu, chưa đồng bộ nhập kho thực tế vào MySQL; cần hoàn thiện trước khi dùng để quản lý tồn thực tế.'],
 ['Làm sao quét mã vạch sản phẩm khi bán hàng?','Có thể dùng máy quét USB/Bluetooth ở chế độ bàn phím: đặt con trỏ vào ô tìm kiếm sản phẩm, quét mã (máy thường tự gửi Enter). Hoặc bấm Quét bằng camera trên trình duyệt hỗ trợ BarcodeDetector; cần cấp quyền camera và chạy localhost/HTTPS. Mã phải được lưu trong trường barcode của sản phẩm.'],
 ['QR thanh toán VietQR có phải mã vạch sản phẩm không?','Không. QR VietQR chỉ hỗ trợ chuyển khoản. Mã vạch sản phẩm được dùng để tra cứu sản phẩm và thêm vào giỏ hàng.'],
 ['Dự báo AI có đảm bảo chính xác tuyệt đối không?','Không. Dự báo được tính từ dữ liệu lịch sử bán hàng và đặc trưng thời gian. Hãy xem kèm sai số, dữ liệu đầu vào, tồn kho hiện tại và tình hình thực tế trước khi quyết định nhập.'],
 ['Tôi nên làm gì nếu thanh toán báo lỗi hoặc mạng bị ngắt?','Không bấm thanh toán liên tục. Mở lịch sử hóa đơn để kiểm tra đơn đã được ghi nhận chưa; nếu chưa rõ, báo quản lý kiểm tra trước khi thử lại.'],
];
$businessFaq=[
 'coffee'=>['Quán cà phê / trà: Có thể tổ chức danh mục theo cà phê, trà, trà sữa, bánh và topping; thống nhất đơn vị/biến thể trước khi nhập hàng.'],
 'restaurant'=>['Nhà hàng: Nên phân nhóm món ăn, món uống và món thêm; rà soát định lượng/đơn vị bán để số liệu số lượng bán có ý nghĩa.'],
 'eatery'=>['Quán ăn: Có thể phân nhóm món chính, món phụ, đồ uống và phần thêm; kiểm tra giá và tình trạng món trước khi bán.'],
 'grocery'=>['Tạp hóa: Ưu tiên mã vạch, đơn vị đóng gói và mức tồn tối thiểu; chú ý cùng mặt hàng có thể có nhiều quy cách.'],
 'materials'=>['Vật liệu xây dựng: Kiểm tra đơn vị tính (bao, kg, mét, khối, cây…), quy cách và giá bán trước khi tạo phiếu nhập hoặc đơn hàng.'],
 'other'=>['Lĩnh vực khác: Chủ cửa hàng có thể tự tổ chức danh mục theo cách kinh doanh; thống nhất tên hàng và đơn vị tính để báo cáo, dự báo không bị phân mảnh.'],
];
?>
<!DOCTYPE html><html lang="<?=sales_locale()?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=ui('Trung tâm trợ giúp','Help Center')?> | SALES AI</title><link rel="stylesheet" href="assets/css/style.css"><link rel="stylesheet" href="assets/css/session_extras.css"><style>
.help-wrap{max-width:1100px;margin:0 auto}.help-intro{background:linear-gradient(120deg,#eff6ff,#f8fafc);border:1px solid #dbeafe;border-radius:16px;padding:22px;margin-bottom:20px}.help-intro h2{margin:0 0 8px;color:#12345b}.help-intro p{margin:0;color:#475569;line-height:1.65}.help-section{background:var(--card-bg,#fff);border:1px solid var(--border-color,#e2e8f0);border-radius:14px;padding:18px;margin:16px 0}.help-section h2{font-size:18px;margin:0 0 14px}.help-step{border:1px solid #e2e8f0;border-radius:12px;margin:10px 0;overflow:hidden;background:#fff}.help-step summary{cursor:pointer;list-style:none;padding:14px 16px;display:flex;align-items:center;gap:12px}.help-step summary::-webkit-details-marker{display:none}.help-num{flex:0 0 30px;height:30px;border-radius:50%;display:grid;place-items:center;background:#eaf2ff;color:#1d4ed8;font-weight:700}.help-step-title{font-weight:700;color:#172b4d}.help-step-short{display:block;font-size:12px;color:#64748b;margin-top:4px;font-weight:400}.help-step-body{padding:0 18px 17px 58px;color:#334155;font-size:13px;line-height:1.7}.help-step-body p{margin:8px 0}.help-link{display:inline-flex;align-items:center;gap:6px;margin-top:6px;color:#1d4ed8;font-weight:700;text-decoration:none}.help-link:hover{text-decoration:underline}.help-faq details{border-bottom:1px solid #e2e8f0;padding:12px 2px}.help-faq summary{cursor:pointer;font-weight:650;color:#1e293b}.help-faq p{font-size:13px;line-height:1.7;color:#475569;margin:9px 0 3px}.help-sector{border-left:4px solid #2563eb;background:#eff6ff;padding:13px 15px;border-radius:8px;color:#334155;line-height:1.65;font-size:13px}.help-role{display:inline-block;padding:5px 9px;border-radius:20px;background:#e0ecff;color:#1d4ed8;font-size:12px;font-weight:700;margin-bottom:9px}body[data-sales-theme=dark] .help-intro{background:#1e3550;border-color:#365879}body[data-sales-theme=dark] .help-intro h2,body[data-sales-theme=dark] .help-intro p,body[data-sales-theme=dark] .help-step-title,body[data-sales-theme=dark] .help-faq summary{color:#e6effa}body[data-sales-theme=dark] .help-step{background:#1d293b;border-color:#526781}body[data-sales-theme=dark] .help-step-body,body[data-sales-theme=dark] .help-faq p{color:#cbd5e1}body[data-sales-theme=dark] .help-sector{background:#203552;color:#e6effa}
</style></head><body><div class="app-container"><?php include 'includes/sidebar.php';?><main class="main-content"><?php include 'includes/header.php';?><div class="page-content"><div class="help-wrap">
<section class="help-intro"><span class="help-role"><?=sales_escape(ui_role($role))?></span><h2>Trung tâm trợ giúp & A&Q</h2></section>

<section class="help-section"><h2>Quy trình sử dụng dành cho <?=sales_escape(ui_role($role))?></h2><?php foreach($steps as $i=>$step):?><details class="help-step"><summary><span class="help-num"><?=$i+1?></span><span><span class="help-step-title"><?=sales_escape($step[0])?></span><span class="help-step-short"><?=sales_escape($step[1])?></span></span></summary><div class="help-step-body"><p><strong>Cách thực hiện:</strong> <?=sales_escape($step[1])?></p><p><strong>Lưu ý:</strong> <?=sales_escape($step[3])?></p><p><strong>Kết quả:</strong> <?=sales_escape($step[4])?></p><a class="help-link" href="<?=sales_escape(sales_url($step[2]))?>">Mở chức năng tương ứng <span aria-hidden="true">→</span></a></div></details><?php endforeach;?></section>
<section class="help-section"><h2>Lưu ý theo loại hình kinh doanh</h2><div class="help-sector"><?=sales_escape($businessFaq[$business][0]??$businessFaq['other'][0])?></div></section>
<section class="help-section help-faq"><h2>A&Q riêng cho <?=sales_escape(ui_role($role))?></h2><?php foreach(($roleFaq[$role]??[]) as $faq):?><details><summary><?=sales_escape($faq[0])?></summary><p><?=sales_escape($faq[1])?></p></details><?php endforeach;?></section>
<section class="help-section help-faq"><h2>A&Q – Câu hỏi thường gặp</h2><?php foreach($faqs as $faq):?><details><summary><?=sales_escape($faq[0])?></summary><p><?=sales_escape($faq[1])?></p></details><?php endforeach;?></section>
<section class="help-section help-faq"><h2>Câu hỏi bổ sung theo <?=sales_escape($businessName)?></h2><details open><summary>Cần lưu ý gì khi quản lý hàng hóa trong lĩnh vực này?</summary><p><?=sales_escape($businessFaq[$business][0]??$businessFaq['other'][0])?></p></details><details><summary>Danh mục mẫu có bắt buộc phải sử dụng không?</summary><p>Không. Danh mục mẫu chỉ là gợi ý ban đầu. Cửa hàng có thể tạo, điều chỉnh danh mục theo nghiệp vụ thực tế; nên giữ cách đặt tên và đơn vị tính nhất quán để thống kê và dự báo tốt hơn.</p></details></section>
</div></div><?php include 'includes/footer.php';?></main></div><script src="assets/js/main.js"></script></body></html>

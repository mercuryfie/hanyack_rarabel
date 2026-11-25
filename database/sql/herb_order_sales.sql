-- 수기주문(영업사원 주문) 기록 (Mypharm/orderList > 수기주문등록, App\Livewire\Pharm\ManualOrder).
-- 주문 자체는 기존 방식대로 herb_order / herb_order_goods에 들어가고, 어떤 영업사원이 넣은
-- 주문인지는 herb_order를 바꾸지 않고 이 테이블에 남긴다 (주문 1건 = 1행).
-- 수기주문 여부는 기존 컬럼 herb_order.od_ortype(주문방식)에도 남긴다: 1 = 일반(기본값), 2 = 수기주문.
-- 주문내역 목록(Api/Load_Pharm_Order)의 '구분' 칸은 od_ortype = 2 또는 이 테이블의 행으로 수기주문을 표시한다.
-- dev DB에 실행 후, 운영 DB에도 같은 문장을 실행해야 한다 (MIGRATION.md).

CREATE TABLE IF NOT EXISTS `herb_order_sales` (
  `seq` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'PK',
  `fk_odcode` varchar(50) NOT NULL DEFAULT '' COMMENT '주문코드 herb_order.od_code',
  `fk_sales_uid` int(11) NOT NULL DEFAULT 0 COMMENT '주문한 영업사원 herb_pharm_sales_member.uid (0 = 영업사원 없이 관리자가 등록)',
  `fk_micode` varchar(20) NOT NULL DEFAULT '' COMMENT '약재상 코드 herb_company.mi_code',
  `reg_uid` int(11) NOT NULL DEFAULT 0 COMMENT '입력한 로그인 계정 herb_member.uid',
  `reg_date` datetime NOT NULL DEFAULT current_timestamp() COMMENT '등록일',
  PRIMARY KEY (`seq`),
  UNIQUE KEY `fk_odcode` (`fk_odcode`),
  KEY `idx_order_sales` (`fk_micode`,`fk_sales_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='수기주문 영업사원 기록';

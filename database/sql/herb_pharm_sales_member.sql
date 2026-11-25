-- 약재상 영업사원 (Mypharm/salesMember, App\Livewire\Pharm\SalesMember).
-- herb_member를 본뜸: 아이디/비밀번호/이름/소속(fk_micode)/연락처/이메일/사용여부.
-- passwd는 herb_member와 같은 MySQL PASSWORD() 형식('*' + 대문자 SHA1(SHA1 바이너리)),
-- 앱이 PHP에서 계산해 넣는다 (SalesMemberRepository::passwordHash). 나중에 영업사원 로그인을
-- 만들면 LegacyMemberProvider와 같은 방식으로 확인하면 된다.
-- dev DB에 실행 후, 운영 DB에도 같은 문장을 실행해야 한다 (MIGRATION.md).

CREATE TABLE IF NOT EXISTS `herb_pharm_sales_member` (
  `uid` int(11) NOT NULL AUTO_INCREMENT COMMENT '일련번호',
  `userid` varchar(20) NOT NULL DEFAULT '' COMMENT '아이디',
  `passwd` varchar(50) NOT NULL DEFAULT '' COMMENT '비밀번호 (MySQL PASSWORD() 형식, herb_member와 같음)',
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '영업사원 이름',
  `fk_micode` varchar(20) NOT NULL DEFAULT '' COMMENT '소속 약재상 코드(herb_company.mi_code)',
  `mobile` varchar(15) NOT NULL DEFAULT '' COMMENT '전화번호',
  `email` varchar(50) NOT NULL DEFAULT '' COMMENT '이메일',
  `memo` varchar(256) NOT NULL DEFAULT '' COMMENT '메모',
  `is_use` tinyint(4) NOT NULL DEFAULT 1 COMMENT '0:사용안함,1:사용함',
  `indate` datetime NOT NULL DEFAULT current_timestamp() COMMENT '등록일',
  `update_date` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp() COMMENT '수정일',
  PRIMARY KEY (`uid`),
  UNIQUE KEY `userid` (`userid`),
  KEY `idx_pharm_sales_member` (`fk_micode`,`is_use`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='약재상 영업사원';

-- 千墨 PPT 知识库 · 表结构
-- install.php 会自动执行，也可以手动在 phpMyAdmin 里跑

CREATE TABLE IF NOT EXISTS `resources` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `keyword`    VARCHAR(64)  NOT NULL COMMENT '唯一关键词，用户在公众号里发的词',
  `category`   VARCHAR(32)  NOT NULL DEFAULT '其他',
  `url`        VARCHAR(512) NOT NULL COMMENT '网盘链接',
  `code`       VARCHAR(16)  NOT NULL DEFAULT '' COMMENT '提取码',
  `intro`      VARCHAR(255) NOT NULL DEFAULT '' COMMENT '回复前缀',
  `outro`      VARCHAR(255) NOT NULL DEFAULT '' COMMENT '回复后缀',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_keyword` (`keyword`),
  KEY `idx_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `queries` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `openid`     VARCHAR(64)  NOT NULL DEFAULT '',
  `content`    VARCHAR(255) NOT NULL DEFAULT '' COMMENT '用户发的原文',
  `matched`    VARCHAR(64)  NOT NULL DEFAULT '' COMMENT '命中的关键词，未命中记 -',
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_matched` (`matched`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

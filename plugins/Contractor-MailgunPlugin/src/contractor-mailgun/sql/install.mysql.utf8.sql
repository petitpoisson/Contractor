CREATE TABLE IF NOT EXISTS `#__ctr_contract_mailgun` (
  `contract_id` int(10) unsigned NOT NULL,
  `mg_enabled` tinyint(1) unsigned NOT NULL DEFAULT 0,
  `mg_domain` varchar(255) NOT NULL DEFAULT '',
  `mg_cost` decimal(10,4) NOT NULL DEFAULT 0.0000,
  `mg_note` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`contract_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
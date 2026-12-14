-- Simulated T04 identity schema (bigint ids, no T05 columns).
-- Applied only to the isolated almira_upgrade_test database by
-- verify_t04_upgrade.sh. Never apply to almira or almira_test.

CREATE TABLE migrations (
  id int unsigned not null auto_increment primary key,
  migration varchar(255) not null,
  batch int not null
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO migrations (migration, batch)
VALUES ('0001_01_01_000000_create_users_table', 1);

CREATE TABLE users (
  id bigint unsigned not null auto_increment primary key,
  name varchar(255) not null,
  email varchar(255) not null,
  email_verified_at timestamp null,
  password varchar(255) not null,
  remember_token varchar(100) null,
  created_at timestamp null,
  updated_at timestamp null,
  unique key users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_reset_tokens (
  email varchar(255) not null primary key,
  token varchar(255) not null,
  created_at timestamp null
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sessions (
  id varchar(255) not null primary key,
  user_id bigint unsigned null,
  ip_address varchar(45) null,
  user_agent text null,
  payload longtext not null,
  last_activity int not null,
  key sessions_user_id_index (user_id),
  key sessions_last_activity_index (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

USE rab_management;
CREATE TABLE IF NOT EXISTS audit_logs (
 id VARCHAR(100) PRIMARY KEY,
 user_id VARCHAR(80) NOT NULL DEFAULT '',
 username VARCHAR(80) NOT NULL,
 name VARCHAR(160) NOT NULL,
 role VARCHAR(30) NOT NULL,
 action VARCHAR(80) NOT NULL,
 description TEXT NOT NULL,
 entity_type VARCHAR(60) NOT NULL DEFAULT '',
 entity_id VARCHAR(120) NOT NULL DEFAULT '',
 ip_address VARCHAR(45) NOT NULL DEFAULT '',
 user_agent VARCHAR(500) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_audit_created(created_at),
 INDEX idx_audit_user(user_id),
 INDEX idx_audit_action(action)
) ENGINE=InnoDB;

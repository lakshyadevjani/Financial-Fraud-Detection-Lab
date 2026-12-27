-- Schema only. Import into a NEW empty, private demo database.
-- No real customer data, passwords, encryption keys or transaction records.
CREATE TABLE accountdetails (
  sno INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  accID INT NOT NULL UNIQUE,
  name VARCHAR(50) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  balance DECIMAL(14,2) NOT NULL,
  CHECK (balance >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE history (
  sno INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  payer VARCHAR(50) NOT NULL,
  payerAcc INT NOT NULL,
  payee VARCHAR(50) NOT NULL,
  payeeAcc INT NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  time DATETIME NOT NULL,
  request_id CHAR(64) NOT NULL UNIQUE,
  CHECK (amount > 0),
  CHECK (payerAcc <> payeeAcc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

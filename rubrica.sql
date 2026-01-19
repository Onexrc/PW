CREATE TABLE rubrica (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    unsubscribe_token VARCHAR(64) UNIQUE;
	created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

// Query da fare dopo se non funziona quella sopra
ALTER TABLE rubrica ADD COLUMN unsubscribe_token VARCHAR(64) UNIQUE;
-- Book Swap Library — MySQL 8 / MariaDB 10.4+ schema
-- Import:  mysql -u root -p < schema.sql

CREATE DATABASE IF NOT EXISTS book_swap CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE book_swap;

DROP TABLE IF EXISTS swap_requests;
DROP TABLE IF EXISTS books;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    city          VARCHAR(100) NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE books (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id     INT UNSIGNED NOT NULL,
    title        VARCHAR(200) NOT NULL,
    author       VARCHAR(150) NOT NULL,
    genre        VARCHAR(60)  NOT NULL DEFAULT 'Other',
    book_condition ENUM('new','like_new','good','fair','poor') NOT NULL DEFAULT 'good',
    description  TEXT NULL,
    cover_url    VARCHAR(500) NULL,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_books_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_books_available (is_available),
    INDEX idx_books_genre (genre),
    INDEX idx_books_title (title),
    INDEX idx_books_author (author)
) ENGINE=InnoDB;

-- A request: requester offers one of their books (offered_book) in exchange for owner's book (requested_book).
CREATE TABLE swap_requests (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_id      INT UNSIGNED NOT NULL,
    owner_id          INT UNSIGNED NOT NULL,
    requested_book_id INT UNSIGNED NOT NULL,
    offered_book_id   INT UNSIGNED NOT NULL,
    message           VARCHAR(500) NULL,
    status            ENUM('pending','accepted','declined','cancelled','completed') NOT NULL DEFAULT 'pending',
    status_note       VARCHAR(255) NULL,
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at      TIMESTAMP NULL,
    completed_at      TIMESTAMP NULL,
    updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sr_requester FOREIGN KEY (requester_id)      REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_owner     FOREIGN KEY (owner_id)          REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_requested FOREIGN KEY (requested_book_id) REFERENCES books(id) ON DELETE CASCADE,
    CONSTRAINT fk_sr_offered   FOREIGN KEY (offered_book_id)   REFERENCES books(id) ON DELETE CASCADE,
    INDEX idx_sr_owner_status (owner_id, status),
    INDEX idx_sr_requester_status (requester_id, status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Demo data. Every demo account's password is:  password123
-- ---------------------------------------------------------------
INSERT INTO users (name, email, password_hash, city) VALUES
('Ayesha Khan',  'ayesha@example.com', '$2y$10$0OsV4Xda9I2nThbKxCXUSu.MqSgb3EiR/ZxVh8fqRfgMC3caxAB4G', 'Lahore'),
('Bilal Ahmed',  'bilal@example.com',  '$2y$10$0OsV4Xda9I2nThbKxCXUSu.MqSgb3EiR/ZxVh8fqRfgMC3caxAB4G', 'Karachi'),
('Sara Malik',   'sara@example.com',   '$2y$10$0OsV4Xda9I2nThbKxCXUSu.MqSgb3EiR/ZxVh8fqRfgMC3caxAB4G', 'Islamabad');

INSERT INTO books (owner_id, title, author, genre, book_condition, description) VALUES
(1, 'The Alchemist',              'Paulo Coelho',        'Fiction',     'good',     'Paperback, a few pencil notes in the margins.'),
(1, 'Sapiens',                    'Yuval Noah Harari',   'History',     'like_new', 'Read once. Hardcover.'),
(1, 'Atomic Habits',              'James Clear',         'Self-Help',   'good',     NULL),
(2, 'Dune',                       'Frank Herbert',       'Sci-Fi',      'fair',     'Spine is creased but all pages intact.'),
(2, 'The Kite Runner',            'Khaled Hosseini',     'Fiction',     'good',     NULL),
(2, 'Clean Code',                 'Robert C. Martin',    'Technology',  'like_new', 'Great for developers.'),
(3, 'Pride and Prejudice',        'Jane Austen',         'Classics',    'good',     'Penguin Classics edition.'),
(3, 'Thinking, Fast and Slow',    'Daniel Kahneman',     'Psychology',  'new',      'Unread gift copy.'),
(3, 'The Hobbit',                 'J.R.R. Tolkien',      'Fantasy',     'fair',     NULL);

INSERT INTO swap_requests (requester_id, owner_id, requested_book_id, offered_book_id, message) VALUES
(2, 1, 2, 5, 'Would love to read Sapiens — happy to trade The Kite Runner!');

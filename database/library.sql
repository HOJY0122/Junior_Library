
-- =====================================================
-- LIBRARY MANAGEMENT SYSTEM
-- Database Structure Based on Latest 3NF
-- Total: 10 Tables
-- =====================================================

CREATE DATABASE IF NOT EXISTS library_management
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE library_management;


-- =====================================================
-- 1. USER TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS `User` (

    user_id INT(7) NOT NULL,
    email VARCHAR(100) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,

    role ENUM(
        'Student',
        'Staff',
        'Admin'
    ) NOT NULL,

    account_status ENUM(
        'Active',
        'BlackListed'
    ) DEFAULT 'Active',

    profile_picture VARCHAR(255) DEFAULT NULL,

    verified_status BOOLEAN DEFAULT FALSE,

    contact_number VARCHAR(15) NOT NULL,

    PRIMARY KEY (user_id),

    UNIQUE KEY unique_user_email (email)

) ENGINE=InnoDB;


-- =====================================================
-- 2. BOOK TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Book (

    book_id VARCHAR(5) NOT NULL,
    title VARCHAR(255) NOT NULL,
    author VARCHAR(255) NOT NULL,

    book_status ENUM(
        'Available',
        'Borrowed',
        'Lost',
        'Under Repair'
    ) DEFAULT 'Available',

    book_description VARCHAR(255) DEFAULT NULL,

    book_quantity INT NOT NULL DEFAULT 0,

    book_isbn VARCHAR(20) NOT NULL,

    book_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,

    PRIMARY KEY (book_id),

    UNIQUE KEY unique_book_isbn (book_isbn)

) ENGINE=InnoDB;


-- =====================================================
-- 3. LOAN TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Loan (

    loan_id VARCHAR(10) NOT NULL,
    book_id VARCHAR(5) NOT NULL,
    user_id INT(7) NOT NULL,

    loan_date DATE NOT NULL,
    due_date DATE NOT NULL,

    PRIMARY KEY (loan_id),

    CONSTRAINT fk_loan_book
        FOREIGN KEY (book_id)
        REFERENCES Book(book_id),

    CONSTRAINT fk_loan_user
        FOREIGN KEY (user_id)
        REFERENCES `User`(user_id)

) ENGINE=InnoDB;


-- =====================================================
-- 4. FAVOURITE_LIST TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Favourite_List (

    favourite_id VARCHAR(10) NOT NULL,
    user_id INT(7) NOT NULL,
    book_id VARCHAR(5) NOT NULL,

    PRIMARY KEY (favourite_id),

    UNIQUE KEY unique_user_book (user_id, book_id),

    CONSTRAINT fk_favourite_user
        FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    CONSTRAINT fk_favourite_book
        FOREIGN KEY (book_id)
        REFERENCES Book(book_id)

) ENGINE=InnoDB;


-- =====================================================
-- 5. RETURN TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS `Return` (

    return_id VARCHAR(10) NOT NULL,
    loan_id VARCHAR(10) NOT NULL,

    return_date DATE NOT NULL,

    return_status VARCHAR(30) NOT NULL DEFAULT 'Pending',

    PRIMARY KEY (return_id),

    UNIQUE KEY unique_return_loan (loan_id),

    CONSTRAINT fk_return_loan
        FOREIGN KEY (loan_id)
        REFERENCES Loan(loan_id)

) ENGINE=InnoDB;


-- =====================================================
-- 6. PENALTY TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Penalty (

    penalty_id VARCHAR(10) NOT NULL,
    return_id VARCHAR(10) NOT NULL,

    overdue_days INT NOT NULL DEFAULT 0,

    penalty_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,

    penalty_status ENUM(
        'Unpaid',
        'Paid'
    ) DEFAULT 'Unpaid',

    payment_date DATE DEFAULT NULL,

    -- Stripe references (see stripe_checkout.php / payment_success.php)
    stripe_session_id VARCHAR(255) DEFAULT NULL,
    stripe_payment_intent VARCHAR(255) DEFAULT NULL,

    PRIMARY KEY (penalty_id),

    CONSTRAINT fk_penalty_return
        FOREIGN KEY (return_id)
        REFERENCES `Return`(return_id)

) ENGINE=InnoDB;


-- =====================================================
-- 7. FACILITY TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Facility (

    facility_id VARCHAR(7) NOT NULL,

    facility_name VARCHAR(30) NOT NULL,

    facility_description VARCHAR(255) DEFAULT NULL,

    location VARCHAR(50) NOT NULL,

    capacity INT(3) NOT NULL,

    facility_type VARCHAR(30) NOT NULL,

    facility_status ENUM(
        'Available',
        'Booked',
        'Closed',
        'Under Maintenance'
    ) DEFAULT 'Available',

    PRIMARY KEY (facility_id)

) ENGINE=InnoDB;


-- =====================================================
-- 8. BOOKING TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Booking (

    booking_id INT(6) NOT NULL AUTO_INCREMENT,

    user_id INT(7) NOT NULL,

    facility_id VARCHAR(7) NOT NULL,

    booking_date DATE NOT NULL,

    start_time TIME NOT NULL,

    end_time TIME NOT NULL,

    booking_status ENUM(
        'Pending',
        'Booked',
        'Cancelled'
    ) DEFAULT 'Pending',

    PRIMARY KEY (booking_id),

    CONSTRAINT fk_booking_user
        FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    CONSTRAINT fk_booking_facility
        FOREIGN KEY (facility_id)
        REFERENCES Facility(facility_id)

) ENGINE=InnoDB;


-- =====================================================
-- 9. FACILITY_ISSUE TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Facility_Issue (

    issue_id INT(6) NOT NULL AUTO_INCREMENT,

    user_id INT(7) NOT NULL,

    facility_id VARCHAR(7) NOT NULL,

    issue_description VARCHAR(100) NOT NULL,

    report_date DATE NOT NULL,

    issue_status VARCHAR(30) DEFAULT 'Pending',

    PRIMARY KEY (issue_id),

    CONSTRAINT fk_issue_user
        FOREIGN KEY (user_id)
        REFERENCES `User`(user_id),

    CONSTRAINT fk_issue_facility
        FOREIGN KEY (facility_id)
        REFERENCES Facility(facility_id)

) ENGINE=InnoDB;


-- =====================================================
-- 10. REPLY_FACILITY_ISSUE TABLE
-- =====================================================

CREATE TABLE IF NOT EXISTS Reply_Facility_Issue (

    reply_id INT(6) NOT NULL AUTO_INCREMENT,

    issue_id INT(6) NOT NULL,

    admin_reply_message TEXT NOT NULL,

    admin_reply_status VARCHAR(30) DEFAULT 'Pending',

    image_file VARCHAR(255) DEFAULT NULL,

    reply_date DATE NOT NULL,

    PRIMARY KEY (reply_id),

    CONSTRAINT fk_reply_issue
        FOREIGN KEY (issue_id)
        REFERENCES Facility_Issue(issue_id)

) ENGINE=InnoDB;


-- =====================================================
-- SAMPLE FACILITY DATA
-- =====================================================

INSERT IGNORE INTO Facility (
    facility_id,
    facility_name,
    facility_description,
    location,
    capacity,
    facility_type,
    facility_status
)

VALUES

(
    'F000001',
    'Badminton Court',
    'Facility for badminton activities.',
    'Sports Area',
    10,
    'Sports',
    'Available'
),

(
    'F000002',
    'Discussion Room',
    'Room for group discussion and study.',
    'Library Level 2',
    8,
    'Study Room',
    'Available'
),

(
    'F000003',
    'Computer Room',
    'Room equipped with computers.',
    'Library Level 1',
    30,
    'Computer Lab',
    'Available'
);


-- =====================================================
-- END OF DATABASE STRUCTURE
-- Total: 10 Tables
-- Login_Attempt: Not Required
-- Audit_Log: Not Required
-- =====================================================
-- Disposable database only
CREATE TABLE tripitaka91_91book_line(book_id INT,book_pages INT,book_pages_sub VARCHAR(4),book_lines INT,book_detail TEXT);
INSERT INTO tripitaka91_91book_line VALUES(1,2,'ก',3,'ข้อความ'),(1,2,'',3,'อื่น'),(1,2,'ก',4,'อีกบรรทัด');
CREATE TABLE log_edit(tripitaka91_book INT,tripitaka91_page INT,tripitaka91_page_sub VARCHAR(4),tripitaka91_line INT,
tripitaka91_user VARCHAR(150),tripitaka91_wordcorrect TEXT,tripitaka91_wordincorrect TEXT,book_detail_new TEXT,tripitaka91_dateadd DATETIME DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE log_edit_confirm LIKE log_edit;
ALTER TABLE log_edit_confirm ADD tripitaka91_dateconfirm TIMESTAMP DEFAULT CURRENT_TIMESTAMP;
CREATE TABLE log_edit_dispute LIKE log_edit;
ALTER TABLE log_edit_dispute ADD status INT DEFAULT 0, ADD resolved_by VARCHAR(150), ADD resolved_at DATETIME;
CREATE TABLE log_edit_history LIKE log_edit;
ALTER TABLE log_edit_history ADD id INT PRIMARY KEY AUTO_INCREMENT, ADD source VARCHAR(30);
CREATE TABLE log_edit_audio_review(history_id INT PRIMARY KEY);
CREATE TABLE log_speak(words VARCHAR(150),words_speak VARCHAR(150),speak_suscess INT);
ALTER TABLE tripitaka91_91book_line ADD book_detail_old TEXT, ADD book_line INT;
ALTER TABLE log_edit_history ADD book_detail_old_before TEXT;
ALTER TABLE log_edit_confirm ADD tripitaka91_ip VARCHAR(150);
ALTER TABLE log_edit ADD book_detail_old TEXT, ADD tripitaka91_wordcorrectcomment TEXT,
 ADD tripitaka91_dateedit DATETIME, ADD tripitaka91_dateedit1 DATE, ADD tripitaka91_dateadd1 DATE,
 ADD tripitaka91_ip VARCHAR(50), ADD tripitaka91_wordsum INT, ADD book_confirm INT, ADD book_suscess INT;
CREATE TRIGGER log_edit_history_queue_audio AFTER INSERT ON log_edit_history FOR EACH ROW INSERT INTO log_edit_audio_review VALUES(NEW.id);
ALTER TABLE log_edit_history ADD applied_by VARCHAR(150), ADD reverted_by VARCHAR(150), ADD applied_at DATETIME DEFAULT CURRENT_TIMESTAMP, ADD reverted_at DATETIME, ADD book_detail_before TEXT, ADD book_detail_after TEXT;
INSERT INTO log_edit_history SET tripitaka91_book=1,tripitaka91_page=2,tripitaka91_page_sub='ก',tripitaka91_line=3,applied_by='old',book_detail_before='ก่อน',book_detail_after='หลัง',reverted_at=NOW();

-- An image for an option, shown when something is chosen for it
ALTER TABLE product_options
    ADD COLUMN image_id INT UNSIGNED NULL,
    ADD FOREIGN KEY (image_id) REFERENCES product_images(id) ON DELETE SET NULL;

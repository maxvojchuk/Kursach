USE warehouse_system;

ALTER TABLE orders
    ADD COLUMN shipment_document_id BIGINT UNSIGNED NULL AFTER status,
    ADD CONSTRAINT uq_orders_shipment_document UNIQUE (shipment_document_id),
    ADD CONSTRAINT fk_orders_shipment_document
        FOREIGN KEY (shipment_document_id) REFERENCES documents (id);

# Database

Setup creates the dedicated databases portfolio_ops_demo and portfolio_ops_remote_demo, refusing to proceed if either exists. The first contains branches, customers and collections. The remote database is reserved for the simulator. No destructive reset is provided. Currency amounts use DECIMAL(12,2); business dates are explicit. Seed commits batches of 500 and checks free space on the server data drive. Existing rows prevent reseeding; interrupted seeds need manual investigation.

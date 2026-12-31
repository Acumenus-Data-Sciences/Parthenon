# Stage 1: Builder
FROM rust:1.95.0-bookworm AS builder

# Install git and OpenSSL dev headers needed to build the workspace
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    pkg-config \
    libssl-dev \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /build

# Update this revision and docker/hecate/Cargo.lock together.
ENV HECATE_REV=945f17d3dd1f0617d41f9e3a9e7911b73ce73d05
RUN git init . \
    && git fetch --depth 1 https://github.com/OHDSI/Hecate.git "$HECATE_REV" \
    && git checkout --detach FETCH_HEAD \
    && test "$(git rev-parse HEAD)" = "$HECATE_REV"

# Build the api crate in release mode (standalone crate under api/).
WORKDIR /build/api
COPY docker/hecate/Cargo.lock ./Cargo.lock
RUN cargo build --locked --release --bin hecate-api

# Stage 2: Runtime
FROM debian:bookworm-slim

# Install runtime dependencies: OpenSSL 3 and CA certs for TLS
RUN apt-get update && apt-get install -y --no-install-recommends \
    libssl3 \
    ca-certificates \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Create a non-root user for the service
RUN useradd --system --no-create-home --shell /usr/sbin/nologin hecate

WORKDIR /app

# Copy the compiled binary from the builder stage
COPY --from=builder /build/api/target/release/hecate-api /app/hecate-api

RUN chown hecate:hecate /app/hecate-api && chmod +x /app/hecate-api

USER hecate

# This release splits the legacy CACHE_MAX_CAPACITY setting into three
# required limits. Match Compose's 32 expansions and cap cached 3,072-float
# embeddings at ~48 MiB of vector data inside the 2 GiB service limit.
ENV EXPAND_CACHE_MAX_ENTRIES=32 \
    SEARCH_CACHE_MAX_ENTRIES=1000 \
    EMBEDDING_CACHE_MAX_ENTRIES=4096

EXPOSE 8080

CMD ["/app/hecate-api"]

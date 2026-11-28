# Stage 1: Build Go Poller binary
FROM golang:1.23-alpine AS builder
WORKDIR /src

RUN apk add --no-cache git ca-certificates tzdata

COPY go.mod ./
COPY . .
RUN go mod tidy && go test -v ./... && CGO_ENABLED=0 GOOS=linux GOARCH=amd64 go build -ldflags="-s -w" -o /out/netra-poller ./cmd/poller

# Stage 2: Minimal Alpine runtime (< 25 MB RAM footprint)
FROM alpine:3.20
WORKDIR /app

RUN apk add --no-cache ca-certificates tzdata libcap \
    && setcap cap_net_raw+ep /bin/busybox || true

COPY --from=builder /out/netra-poller /app/netra-poller
RUN setcap cap_net_raw+ep /app/netra-poller || true

ENTRYPOINT ["/app/netra-poller"]

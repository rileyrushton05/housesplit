# syntax=docker/dockerfile:1

FROM nginx:1.30-alpine

LABEL org.opencontainers.image.authors="Riley Rushton" \
      org.opencontainers.image.source="https://github.com/rileyrushton05/housesplit"

COPY default.conf /etc/nginx/conf.d/default.conf
COPY public/ /usr/share/nginx/html/

EXPOSE 80

# 127.0.0.1 since localhost can resolve to ipv6 and fail
HEALTHCHECK --start-period=10s --interval=10s --timeout=5s --retries=3 \
    CMD wget -qO- http://127.0.0.1/health || exit 1

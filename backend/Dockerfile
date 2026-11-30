FROM python:3.11-slim
WORKDIR /app
COPY requirements.txt .
# The build cache keeps finished downloads between attempts on slow connections.
# It is not stored in the final image.
RUN --mount=type=cache,target=/root/.cache/pip \
    pip install --timeout 120 --retries 10 -r requirements.txt
COPY app.py .
COPY model ./model
RUN useradd --no-create-home appuser
USER appuser
EXPOSE 5000
CMD ["gunicorn", "--bind", "0.0.0.0:5000", "--workers", "1", "--threads", "4", "app:app"]

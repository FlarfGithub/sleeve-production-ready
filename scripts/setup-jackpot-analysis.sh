#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
env_dir=storage/app/jackpot-env
python3 -m venv --without-pip "$env_dir"
python3 -m pip --python "$env_dir/bin/python" install --only-binary=:all: numpy==2.5.5 opencv-python-headless==5.1.0.95
base=opencv/opencv_zoo/main/models/face_detection_yunet
curl -fsSL "https://media.githubusercontent.com/media/$base/face_detection_yunet_2023mar.onnx" -o "$env_dir/yunet.part"
printf '%s  %s\n' 8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4 "$env_dir/yunet.part" | sha256sum -c -
curl -fsSL "https://raw.githubusercontent.com/$base/LICENSE" -o "$env_dir/YUNET_LICENSE"
mv "$env_dir/yunet.part" "$env_dir/yunet.onnx"

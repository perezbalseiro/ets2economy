#!/bin/sh
# Compila el plugin (y el programa de prueba) en Linux con MinGW-w64: apt install g++-mingw-w64-x86-64
set -e
cd "$(dirname "$0")"
mkdir -p build
CXX=x86_64-w64-mingw32-g++
FLAGS="-std=c++17 -O2 -Wall -Wextra -Isdk/include -static -s"
$CXX $FLAGS -shared -o build/ets2economy.dll ets2economy.cpp ets2economy.def
$CXX $FLAGS -o build/host.exe test/host.cpp

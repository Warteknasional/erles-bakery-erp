"""
Train and export a lightweight multi-task TensorFlow Lite model (bakery_predictor.tflite)
for Erles Bakery Android app (UAS PML #13: AI Model / TensorFlow Lite).

Inputs (float32[1, 5]):
  0: roti_manis_qty_norm   (qty of Roti Manis / 30.0, clipped [0, 1])
  1: donat_qty_norm        (qty of Donat / 30.0, clipped [0, 1])
  2: total_qty_norm        (total qty / 50.0, clipped [0, 1])
  3: has_large_loyang      (1.0 if cart contains item >= Rp 30.000 else 0.0)
  4: total_price_norm      (total price / 500000.0, clipped [0, 1])

Outputs:
  0: prep_minutes_norm     float32[1, 1] -> estimated baking/packing minutes / 120.0
  1: upsell_probs          float32[1, 3] -> softmax over [0=Donat, 1=Roti Manis, 2=Loyang/Hantaran]
"""

import os
import numpy as np
import tensorflow as tf


def build_dataset(n_samples: int = 1600, seed: int = 42):
    rng = np.random.default_rng(seed)
    x = np.zeros((n_samples, 5), dtype=np.float32)
    y_minutes = np.zeros((n_samples, 1), dtype=np.float32)
    y_upsell = np.zeros((n_samples,), dtype=np.int32)

    for i in range(n_samples):
        roti_qty = int(rng.integers(0, 25))
        donat_qty = int(rng.integers(0, 25))
        if roti_qty == 0 and donat_qty == 0:
            roti_qty = int(rng.integers(1, 6))

        total_qty = roti_qty + donat_qty
        has_loyang = 1.0 if (rng.random() < 0.18 or total_qty >= 28) else 0.0
        est_price = roti_qty * 5200.0 + donat_qty * 4000.0 + (60000.0 if has_loyang > 0.5 else 0.0)

        x[i, 0] = min(roti_qty / 30.0, 1.0)
        x[i, 1] = min(donat_qty / 30.0, 1.0)
        x[i, 2] = min(total_qty / 50.0, 1.0)
        x[i, 3] = has_loyang
        x[i, 4] = min(est_price / 500000.0, 1.0)

        # Realistic Erles Bakery preparation + packaging lead time (10..115 minutes)
        prep_min = 10.0 + (roti_qty * 1.1) + (donat_qty * 0.85) + (28.0 if has_loyang > 0.5 else 0.0)
        prep_min = float(np.clip(prep_min + rng.normal(0.0, 1.5), 10.0, 115.0))
        y_minutes[i, 0] = prep_min / 120.0

        # Complementary recommendation label:
        # 2 = Loyang/Hantaran if large order without loyang yet or high spend
        # 0 = Donat if cart has more Roti Manis than Donat
        # 1 = Roti Manis otherwise
        if total_qty >= 10 and has_loyang < 0.5:
            y_upsell[i] = 2
        elif roti_qty >= donat_qty:
            y_upsell[i] = 0
        else:
            y_upsell[i] = 1

    return x, y_minutes, y_upsell


def main():
    os.environ["TF_CPP_MIN_LOG_LEVEL"] = "2"
    x, y_min, y_up = build_dataset()

    inputs = tf.keras.Input(shape=(5,), name="cart_features")
    h = tf.keras.layers.Dense(24, activation="relu")(inputs)
    h = tf.keras.layers.Dense(16, activation="relu")(h)
    out_minutes = tf.keras.layers.Dense(1, activation="sigmoid", name="prep_minutes_norm")(h)
    out_upsell = tf.keras.layers.Dense(3, activation="softmax", name="upsell_probs")(h)

    model = tf.keras.Model(inputs=inputs, outputs=[out_minutes, out_upsell])
    model.compile(
        optimizer=tf.keras.optimizers.Adam(learning_rate=0.005),
        loss={
            "prep_minutes_norm": "mse",
            "upsell_probs": "sparse_categorical_crossentropy",
        },
        metrics={
            "prep_minutes_norm": "mae",
            "upsell_probs": "accuracy",
        },
    )

    history = model.fit(
        x,
        {"prep_minutes_norm": y_min, "upsell_probs": y_up},
        epochs=45,
        batch_size=32,
        validation_split=0.15,
        verbose=0,
    )

    val_mae_min = history.history["val_prep_minutes_norm_mae"][-1] * 120.0
    val_acc = history.history["val_upsell_probs_accuracy"][-1] * 100.0
    print(f"Training done -> val_mae={val_mae_min:.2f} min, val_upsell_acc={val_acc:.1f}%")

    converter = tf.lite.TFLiteConverter.from_keras_model(model)
    tflite_bytes = converter.convert()

    out_path = os.path.abspath(
        os.path.join(os.path.dirname(__file__), "..", "mobile", "app", "src", "main", "assets", "bakery_predictor.tflite")
    )
    os.makedirs(os.path.dirname(out_path), exist_ok=True)
    with open(out_path, "wb") as f:
        f.write(tflite_bytes)

    print(f"Exported TFLite model: {out_path} ({len(tflite_bytes)} bytes)")

    # Verify inference with TFLite Interpreter
    interpreter = tf.lite.Interpreter(model_path=out_path)
    interpreter.allocate_tensors()
    in_details = interpreter.get_input_details()
    out_details = interpreter.get_output_details()

    print("Input details:", [(d["index"], d["name"], d["shape"], d["dtype"].__name__) for d in in_details])
    print("Output details:", [(d["index"], d["name"], d["shape"], d["dtype"].__name__) for d in out_details])

    # Test sample: 3 Roti Manis, 0 Donat, total 3, no loyang, Rp 15.000
    sample = np.array([[3 / 30.0, 0.0, 3 / 50.0, 0.0, 15000 / 500000.0]], dtype=np.float32)
    interpreter.set_tensor(in_details[0]["index"], sample)
    interpreter.invoke()
    for d in out_details:
        print("Test output", d["name"], "=", interpreter.get_tensor(d["index"]).tolist())


if __name__ == "__main__":
    main()

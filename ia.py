import pandas as pd
import matplotlib.pyplot as plt
from sklearn.linear_model import LinearRegression

# 1. Leer datos
def cargar_datos(filepath):
    try:
        df = pd.read_excel(filepath, engine='openpyxl')
        df['Fecha'] = pd.to_datetime(df['Fecha'])
        df = df.dropna()
        return df
    except FileNotFoundError:
        raise FileNotFoundError("El archivo especificado no existe. Verifica la ruta.")
    except Exception as e:
        raise Exception(f"Error al cargar los datos: {e}")

# 2. Análisis de eficiencia
def analizar_eficiencia(df):
    df['Eficiencia_Leche'] = df['Produccion_kg'] / df['Leche_usada']
    df['Eficiencia_Azucar'] = df['Produccion_kg'] / df['Azucar_usada']
    return df

# 3. Análisis de productividad
def analizar_productividad(df):
    df['Productividad'] = df['Produccion_kg'] / df['Horas_trabajo']
    return df

# 4. Análisis de ventas
def analizar_ventas(df):
    ventas_analysis = df.groupby(pd.Grouper(key='Fecha', freq='M')).agg({
        'Ventas': 'sum',
        'Clientes_visitantes': 'mean',
        'Yogurt_defectuoso': 'sum'
    })
    ventas_analysis['Tasa_Conversion'] = ventas_analysis['Ventas'] / ventas_analysis['Clientes_visitantes']
    return ventas_analysis

# 5. Modelo predictivo
def crear_modelo_prediccion(df):
    required_columns = ['Produccion_kg', 'Clientes_visitantes', 'Ventas']
    for col in required_columns:
        if col not in df.columns:
            raise ValueError(f"Falta la columna '{col}' en el DataFrame.")
    
    X = df[['Produccion_kg', 'Clientes_visitantes']]
    y = df['Ventas']
    
    model = LinearRegression()
    model.fit(X, y)
    
    df['Prediccion_Ventas'] = model.predict(X)
    return df, model

# 6. Previsión futura
def prevision_futura(model, df):
    future_data = pd.DataFrame({
        'Produccion_kg': [1200, 1300, 1400],
        'Clientes_visitantes': [400, 450, 500],
        'Costos': [300, 320, 350],
        'Eficiencia_Leche': [1.6, 1.7, 1.8],
        'Eficiencia_Azucar': [2.1, 2.2, 2.3],
    })

    future_data['Prediccion_Ventas'] = model.predict(future_data[['Produccion_kg', 'Clientes_visitantes']])
    return future_data

# 7. Visualización
def generar_reportes(df):
    plt.figure(figsize=(12, 6))
    
    # Gráfico de eficiencia
    plt.subplot(2, 2, 1)
    df.plot(x='Fecha', y=['Eficiencia_Leche', 'Eficiencia_Azucar'], ax=plt.gca())
    plt.title('Eficiencia de Recursos')
    
    # Gráfico de productividad
    plt.subplot(2, 2, 2)
    df.plot(x='Fecha', y='Productividad', ax=plt.gca(), color='green')
    plt.title('Productividad Laboral')
    
    # Gráfico de ventas
    plt.subplot(2, 2, 3)
    ventas = analizar_ventas(df)
    ventas.plot(y='Ventas', ax=plt.gca(), color='red')
    plt.title('Tendencias de Ventas Mensuales')
    
    plt.tight_layout()
    plt.savefig('reporte_analisis.png')
    plt.close()

# 8. Simulación de escenarios
def simulacion_escenarios(model, df):
    escenarios = [
        {'Produccion_kg': df['Produccion_kg'].mean() * 1.1, 'Clientes_visitantes': 450}, 
        {'Produccion_kg': df['Produccion_kg'].mean(), 'Clientes_visitantes': 500},       
        {'Produccion_kg': df['Produccion_kg'].mean(), 'Eficiencia_Leche': 1.8},         
    ]

    print("\\n🔮 Simulación de Escenarios:")
    for i, escenario in enumerate(escenarios, 1):
        X = pd.DataFrame([escenario])
        prediccion = model.predict(X[['Produccion_kg', 'Clientes_visitantes']])
        print(f"Escenario {i}: Predicción de Ventas: {prediccion[0]}")

# Ejecutar análisis
def main():
    try:
        # Cargar datos
        df = cargar_datos('yogurt_data.xlsx')
        
        # Ejecutar análisis
        df = analizar_eficiencia(df)
        df = analizar_productividad(df)
        df, model = crear_modelo_prediccion(df)
        
        # Generar reportes
        generar_reportes(df)
        
        # Interpretar resultados clave
        eficiencia_meta = 1.8
        productividad_meta = 120
        print("\\n🔑 Resultados Clave:")
        print(f"- Eficiencia promedio: Leche: {df['Eficiencia_Leche'].mean():.2f} kg yogurt/litro ({(df['Eficiencia_Leche'].mean() / eficiencia_meta) * 100:.2f}% del objetivo)")
        print(f"- Productividad promedio: {df['Productividad'].mean():.2f} kg/hora ({(df['Productividad'].mean() / productividad_meta) * 100:.2f}% del objetivo)")
        
        # Previsión futura
        future_data = prevision_futura(model, df)
        print("\\n📊 Proyección de Ventas Futuras:")
        print(future_data)

        # Simulación de escenarios
        simulacion_escenarios(model, df)

        # Guardar resultados
        df.to_excel('analisis_completo.xlsx', index=False)
        print("\\n✅ Análisis completado y guardado con éxito.")
    except Exception as e:
        print(f"❌ Error: {e}")

if __name__ == "__main__":
    main()